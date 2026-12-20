<?php

namespace App\Support;

final class Proxies
{
    /**
     * Trusted by default: localhost and Docker's private range 172.16.0.0/12,
     * which covers Docker bridge/compose networks and Home Assistant's app
     * network (172.30.32.0/23, where the NGINX proxy and Cloudflared apps run).
     * A proxy elsewhere on the LAN must be listed in TRUSTED_PROXIES.
     */
    public const DEFAULT = '127.0.0.1,::1,172.16.0.0/12';
}
