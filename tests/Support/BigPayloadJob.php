<?php

namespace Tests\Support;

use Illuminate\Bus\Batchable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class BigPayloadJob implements ShouldQueue
{
    use Batchable, Queueable;

    public function __construct(public string $rows) {}

    public function handle(): void {}
}
