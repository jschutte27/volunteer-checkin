<?php

namespace Tests\Feature;

use App\Queue\ChunkedDatabaseQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\Support\BigPayloadJob;
use Tests\TestCase;

class ChunkedQueueTest extends TestCase
{
    use RefreshDatabase;

    public function test_bulk_dispatch_is_written_in_batches_under_the_size_limit(): void
    {
        config(['queue.default' => 'database']);
        $this->assertInstanceOf(ChunkedDatabaseQueue::class, Queue::connection('database'));

        // Like a big CSV import: 120 jobs x ~60 KB = ~7 MB in one dispatch.
        $jobs = collect(range(1, 120))->map(fn () => new BigPayloadJob(Str::random(60_000)))->all();

        $inserts = [];
        DB::listen(function ($query) use (&$inserts) {
            if (str_starts_with(strtolower($query->sql), 'insert into "jobs"')) {
                $inserts[] = array_sum(array_map(fn ($b) => is_string($b) ? strlen($b) : 0, $query->bindings));
            }
        });

        Bus::batch($jobs)->onConnection('database')->dispatch();

        $this->assertSame(120, DB::table('jobs')->count());
        $this->assertGreaterThan(1, count($inserts));
        $this->assertLessThan(ChunkedDatabaseQueue::MAX_BYTES + 200_000, max($inserts));
    }

    public function test_single_jobs_still_queue_normally(): void
    {
        config(['queue.default' => 'database']);

        dispatch(new BigPayloadJob('small'));

        $this->assertSame(1, DB::table('jobs')->count());
    }
}
