#!/usr/bin/env bash
# Export volunteers, ministries and check-ins from a backup (.bak) of the legacy
# Love INC Check-In SQL Server database to CSV files for the admin panel's
# Import buttons (Ministries, Volunteers, Check-ins).
#
#   docker/legacy/export-legacy-bak.sh "/path/to/backup.bak" [output-dir]
#
# Runs a throwaway SQL Server (Developer edition) container, restores the
# backup into it (the .bak is mounted read-only), writes the CSVs and removes
# the container. Needs Docker and python3. Only the check-in tables are read.
#
# The CSVs contain volunteers' personal details: keep them out of git and
# delete them after importing.
# Needs bash: re-run with bash if started as `sh script.sh` (dash on Debian/Ubuntu).
if [ -z "${BASH_VERSION:-}" ]; then exec bash "$0" "$@"; fi
set -euo pipefail

BAK="${1:?Usage: $0 /path/to/backup.bak [output-dir]}"
OUT="${2:-./legacy-export}"
IMAGE="mcr.microsoft.com/mssql/server:2022-latest"
NAME="legacy-mssql-export-$$"

[ -f "$BAK" ] || { echo "Backup not found: $BAK" >&2; exit 1; }
mkdir -p "$OUT"
chmod 700 "$OUT"
OUT="$(cd "$OUT" && pwd)"

# Random sa password, only kept in this process and the throwaway container.
PW="Tmp$(head -c 18 /dev/urandom | od -An -tx1 | tr -d ' \n')Aa1!"

cleanup() { docker rm -f "$NAME" >/dev/null 2>&1 || true; }
trap cleanup EXIT

echo "Starting a temporary SQL Server…" >&2
docker run -d --name "$NAME" -e ACCEPT_EULA=Y -e MSSQL_PID=Developer -e "MSSQL_SA_PASSWORD=$PW" \
  -v "$(realpath "$BAK"):/backup/legacy.bak:ro" "$IMAGE" >/dev/null

sql() { docker exec "$NAME" /opt/mssql-tools18/bin/sqlcmd -C -S localhost -U sa -P "$PW" -b "$@"; }

for _ in $(seq 1 60); do
  sql -Q "SELECT 1" >/dev/null 2>&1 && break
  sleep 2
done

echo "Restoring the backup…" >&2
# Logical file names differ between installations: read them from the backup.
FILES=$(sql -h -1 -W -s"|" -Q "SET NOCOUNT ON; RESTORE FILELISTONLY FROM DISK='/backup/legacy.bak'" | awk -F'|' 'NF>2 {print $1"|"$3}')
MOVES=""
while IFS='|' read -r logical type; do
  [ -z "$logical" ] && continue
  ext=$([ "$type" = "L" ] && echo ldf || echo mdf)
  MOVES="$MOVES, MOVE '$logical' TO '/var/opt/mssql/data/${logical}.${ext}'"
done <<< "$FILES"
sql -Q "RESTORE DATABASE LegacyCheckIn FROM DISK='/backup/legacy.bak' WITH REPLACE${MOVES}" >/dev/null

# Each query returns JSON (FOR JSON), turned into CSV by python below.
export_csv() {
  local file="$1" query="$2"
  sql -d LegacyCheckIn -y 0 -Q "SET NOCOUNT ON; ${query} FOR JSON PATH, INCLUDE_NULL_VALUES" \
    | python3 -I -c '
import csv, json, sys
text = "".join(line.rstrip("\r\n") for line in sys.stdin)
# Skip the column header sqlcmd prints before the JSON.
start, end = text.find("["), text.rfind("]")
rows = json.loads(text[start:end + 1]) if start != -1 else []
out = csv.writer(open(sys.argv[1], "w", newline="", encoding="utf-8"))
if rows:
    out.writerow(rows[0].keys())
    for r in rows:
        out.writerow(["" if v is None else v for v in r.values()])
print(f"{sys.argv[1]}: {len(rows)} rows", file=sys.stderr)
' "$OUT/$file"
}

echo "Exporting…" >&2
export_csv ministries.csv "
SELECT ID AS legacy_id, LTRIM(RTRIM(MinistryArea)) AS name,
       CASE WHEN ISNULL(Active, 1) = 1 THEN 1 ELSE 0 END AS active
FROM CHKIN_MinistryAreas ORDER BY ID"

export_csv volunteers.csv "
SELECT ID AS legacy_id, LTRIM(RTRIM(First)) AS first_name, LTRIM(RTRIM(Last)) AS last_name,
       '' AS email,
       NULLIF(LTRIM(RTRIM(PhoneM)), '') AS cell_phone, NULLIF(LTRIM(RTRIM(PhoneH)), '') AS home_phone,
       -- The legacy kiosk looked a numeric scan up by ID: badges carry the volunteer ID.
       CAST(ID AS varchar(20)) AS badge_code,
       NULLIF(LTRIM(RTRIM(Comments)), '') AS comment,
       CASE WHEN Active = 1 THEN 1 ELSE 0 END AS active,
       NULLIF(LTRIM(RTRIM(MinistryArea_Default)), '') AS default_ministry
FROM CHKIN_Users_Names
WHERE LTRIM(RTRIM(First)) <> '' OR LTRIM(RTRIM(Last)) <> ''
ORDER BY ID"

# The legacy auto check-out wrote a check-out ~10.5 hours after check-in and
# the comment 'AutoCheckOut' (or 'Auto Clockout'): flag those rows.
export_csv checkins.csv "
SELECT ID AS legacy_id, UserID AS volunteer_legacy_id, LTRIM(RTRIM(MinistryArea)) AS ministry,
       CONVERT(varchar(19), EventDateTime_IN, 120) AS checked_in_at,
       CONVERT(varchar(19), EventDateTime_Out, 120) AS checked_out_at,
       CASE WHEN Comment IN ('AutoCheckOut', 'Auto Clockout') THEN 1 ELSE 0 END AS auto_checkout,
       CASE WHEN Comment IN ('AutoCheckOut', 'Auto Clockout') THEN NULL ELSE NULLIF(LTRIM(RTRIM(Comment)), '') END AS comment
FROM CHKIN_CheckIN_Log
WHERE EventDateTime_IN IS NOT NULL
ORDER BY ID"

echo "Done. Import in this order: ministries.csv, volunteers.csv, checkins.csv ($OUT)" >&2
