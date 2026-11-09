<?php

use App\Support\Monitoring\SlowPageSampler;
use Illuminate\Support\Facades\Cache;

beforeEach(function () {
    Cache::flush();
});

test('a sampled request adds one duration to the current bucket', function () {
    config(['monitoring.slow_pages.sample_rate' => 1]);

    $this->get('/login')->assertOk();

    $samples = Cache::get('monitoring:slow:'.intdiv(now()->getTimestamp(), 300), []);

    expect($samples)->toHaveCount(1);
});

test('nothing is sampled when the rate is zero and too few samples give no verdict', function () {
    config(['monitoring.slow_pages.sample_rate' => 0]);

    $this->get('/login')->assertOk();

    expect(SlowPageSampler::p95())->toBeNull()
        ->and(Cache::get('monitoring:slow:'.intdiv(now()->getTimestamp(), 300)))->toBeNull();
});
