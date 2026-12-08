<?php

declare(strict_types=1);

use Studiometa\Foehn\Discovery\ExceptionReporterDiscovery;
use Tempest\Reflection\ClassReflector;
use Tests\Fixtures\Reporters\BaseReporter;
use Tests\Fixtures\Reporters\RecordingReporter;
use Tests\Fixtures\Reporters\ReportLog;
use Tests\Fixtures\Reporters\TaggedReporter;

beforeEach(function () {
    wp_stub_reset();
    $this->location = testDiscoveryLocation();
    $this->discovery = new ExceptionReporterDiscovery();
});

describe('ExceptionReporterDiscovery', function () {
    it('keeps the class name of a reporter', function () {
        $this->discovery->discover($this->location, new ClassReflector(RecordingReporter::class));

        expect(iterator_to_array($this->discovery->getItems()))->toBe([['className' => RecordingReporter::class]]);
    });

    it('skips a class that does not implement ExceptionReporter', function () {
        $this->discovery->discover($this->location, new ClassReflector(ReportLog::class));

        expect($this->discovery->getItems())->toHaveCount(0);
    });

    it('skips an abstract class and an interface', function () {
        $this->discovery->discover($this->location, new ClassReflector(BaseReporter::class));
        $this->discovery->discover($this->location, new ClassReflector(TaggedReporter::class));

        expect($this->discovery->getItems())->toHaveCount(0);
    });

    it('registers nothing on apply', function () {
        $this->discovery->discover($this->location, new ClassReflector(RecordingReporter::class));
        $this->discovery->apply();

        expect($GLOBALS['wp_stub_calls'])->toBe([]);
    });

    it('survives the discovery cache', function () {
        $source = new ExceptionReporterDiscovery();
        $location = discoverFixture($source, RecordingReporter::class);
        $restored = restoreThroughCacheFile($source, new ExceptionReporterDiscovery(), $location);

        expect(iterator_to_array($restored->getItems()))->toBe([['className' => RecordingReporter::class]]);
    });
});
