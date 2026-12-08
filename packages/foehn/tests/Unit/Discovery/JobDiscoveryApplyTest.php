<?php

declare(strict_types=1);

use Studiometa\Foehn\Discovery\DiscoveryProblems;
use Studiometa\Foehn\Discovery\JobDiscovery;
use Studiometa\Foehn\Jobs\JobRegistry;
use Studiometa\Foehn\Jobs\JobRunner;
use Studiometa\Foehn\Jobs\JobSerializer;
use Tests\Fixtures\JobDtoFixture;
use Tests\Fixtures\JobHandlerFixture;

beforeEach(function () {
    wp_stub_reset();
    $this->container = bootTestContainer();
    $this->location = testDiscoveryLocation();
    $this->registry = new JobRegistry();
    $this->runner = new JobRunner($this->registry, $this->container);
    $this->discovery = new JobDiscovery($this->registry, $this->runner, new DiscoveryProblems());
});

afterEach(fn() => tearDownTestContainer());

describe('JobDiscovery apply callback', function () {
    it('registers JobRunner::runJob(), not a closure, for the hook of the job', function () {
        $this->discovery->discover($this->location, new \Tempest\Reflection\ClassReflector(JobHandlerFixture::class));
        $this->discovery->apply();

        $callbacks = array_column(array_column(wp_stub_get_calls('add_action'), 'args'), 'callback', 'hook');

        expect($callbacks['foehn/tests/fixtures/job_dto_fixture'])->toBe([$this->runner, 'runJob']);
        expect($callbacks['action_scheduler_begin_execute'])->toBe([$this->runner, 'beginAction']);
    });

    it('runs the handler with the deserialized job when the action fires', function () {
        $receivedJob = null;
        $instance = new class($receivedJob) {
            public function __construct(
                private ?object &$receivedJob,
            ) {}

            public function __invoke(JobDtoFixture $job): void
            {
                $this->receivedJob = $job;
            }
        };
        $this->container->singleton(JobHandlerFixture::class, fn() => $instance);

        $this->discovery->discover($this->location, new \Tempest\Reflection\ClassReflector(JobHandlerFixture::class));
        $this->discovery->apply();

        $callbacks = array_column(array_column(wp_stub_get_calls('add_action'), 'args'), 'callback', 'hook');
        $callbacks['foehn/tests/fixtures/job_dto_fixture'](JobSerializer::serialize(new JobDtoFixture(42, 'csv')));

        expect($receivedJob)->toBeInstanceOf(JobDtoFixture::class);
        expect($receivedJob->importId)->toBe(42);
        expect($receivedJob->source)->toBe('csv');
    });
});
