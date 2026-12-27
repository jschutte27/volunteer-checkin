<?php

namespace App\Queue;

use Illuminate\Queue\DatabaseQueue;

/**
 * Laravel's database queue writes all jobs of a bulk dispatch in one INSERT.
 * A CSV import dispatches its rows as hundreds of jobs at once, so that one
 * statement can exceed MySQL/MariaDB's max_allowed_packet ("MySQL server has
 * gone away"). This writes them in batches of at most MAX_BYTES instead.
 */
class ChunkedDatabaseQueue extends DatabaseQueue
{
    public const MAX_BYTES = 1_000_000;

    public function bulk($jobs, $data = '', $queue = null)
    {
        [$afterCommit, $immediate] = $this->partitionJobsByAfterCommit((array) $jobs);

        if (empty($immediate)) {
            return parent::bulk($jobs, $data, $queue);
        }

        $queue = $this->getQueue($queue);
        $now = $this->availableAt();
        $batch = [];
        $bytes = 0;
        $result = true;

        foreach ($immediate as $job) {
            $delay = is_object($job) ? $this->getAttributeValue($job, \Illuminate\Queue\Attributes\Delay::class, 'delay') : null;
            $record = $this->buildDatabaseRecord(
                $queue,
                $this->createPayload($job, $queue, $data),
                isset($delay) ? $this->availableAt($delay) : $now,
            );
            $size = strlen($record['payload']);

            if ($batch !== [] && $bytes + $size > self::MAX_BYTES) {
                $result = $this->database->table($this->table)->insert($batch) && $result;
                $batch = [];
                $bytes = 0;
            }

            $batch[] = $record;
            $bytes += $size;
        }

        $result = $this->database->table($this->table)->insert($batch) && $result;

        if (! empty($afterCommit)) {
            parent::bulk($afterCommit, $data, $queue);
        }

        return $result;
    }
}
