<?php

declare(strict_types=1);

use Studiometa\Foehn\Trace\RequestTrace;
use Studiometa\Foehn\Trace\RequestTracer;
use Studiometa\Foehn\Trace\SignedRequest;

describe('SignedRequest', function () {
    beforeEach(function () {
        $this->signer = new SignedRequest('a-test-key');
        $this->now = 1_800_000_000;
    });

    it('accepts the signature it made, for the same method and URL, before the expiry', function () {
        $header = $this->signer->header('GET', 'https://acme.test/about/?page=2', $this->now);

        expect($header)->toMatch('/^1800000060\.[0-9a-f]{64}$/');
        expect($this->signer->verify($header, 'GET', '/about/?page=2', $this->now))->toBeTrue();
        expect($this->signer->verify($header, 'get', 'https://acme.test/about/?page=2', $this->now + 59))->toBeTrue();
    });

    it('refuses a wrong signature', function () {
        $header = $this->signer->header('GET', '/about/', $this->now);
        $other = new SignedRequest('another-key')->header('GET', '/about/', $this->now);

        expect($this->signer->verify($other, 'GET', '/about/', $this->now))->toBeFalse();
        $tampered = substr($header, 0, -1) . (str_ends_with($header, '0') ? '1' : '0');

        expect($this->signer->verify($tampered, 'GET', '/about/', $this->now))->toBeFalse();
        expect($this->signer->verify('not-a-signature', 'GET', '/about/', $this->now))->toBeFalse();
        expect($this->signer->verify('', 'GET', '/about/', $this->now))->toBeFalse();
    });

    it('refuses an expired signature, and an expiry more than 60 seconds away', function () {
        $header = $this->signer->header('GET', '/about/', $this->now);

        expect($this->signer->verify($header, 'GET', '/about/', $this->now + 61))->toBeFalse();
        expect($this->signer->verify(
            $this->signer->sign('GET', '/about/', $this->now + 3600),
            'GET',
            '/about/',
            $this->now,
        ))->toBeFalse();
    });

    it('refuses the signature of another URL or another method', function () {
        $header = $this->signer->header('GET', '/about/', $this->now);

        expect($this->signer->verify($header, 'GET', '/contact/', $this->now))->toBeFalse();
        expect($this->signer->verify($header, 'GET', '/about/?page=2', $this->now))->toBeFalse();
        expect($this->signer->verify($header, 'POST', '/about/', $this->now))->toBeFalse();
    });

    it('checks the current request from $_SERVER', function () {
        $header = $this->signer->header('GET', 'https://acme.test/about/', time());
        $server = ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/about/', 'HTTP_X_FOEHN_SMOKE' => $header];

        expect(SignedRequest::hasHeader($server))->toBeTrue();
        expect($this->signer->matches($server))->toBeTrue();
        expect($this->signer->matches([...$server, 'REQUEST_URI' => '/other/']))->toBeFalse();
        expect(SignedRequest::hasHeader(['REQUEST_URI' => '/']))->toBeFalse();
        expect($this->signer->matches(['REQUEST_URI' => '/']))->toBeFalse();
    });

    it('signs the path and the query string of a URL', function () {
        expect(SignedRequest::target('https://acme.test/a/b/?x=1'))->toBe('/a/b/?x=1');
        expect(SignedRequest::target('https://acme.test'))->toBe('/');
        expect(SignedRequest::target('/wp-json/acme/v1/items'))->toBe('/wp-json/acme/v1/items');
    });

    it('has no key when the salts are not defined', function () {
        expect(defined('AUTH_KEY') && defined('AUTH_SALT'))->toBeFalse();
        expect(SignedRequest::fromSalts())->toBeNull();
    });

    it('derives the key from the key and the salt, and refuses a missing, empty or placeholder value', function () {
        $signer = SignedRequest::fromSecrets('acme-key', 'acme-salt');
        $same = new SignedRequest(hash_hmac('sha256', 'foehn-smoke', 'acme-keyacme-salt'));

        expect($signer)->toBeInstanceOf(SignedRequest::class);
        expect($signer?->header('GET', '/about/', $this->now))->toBe($same->header('GET', '/about/', $this->now));
        expect(SignedRequest::fromSecrets('acme-key', null))->toBeNull();
        expect(SignedRequest::fromSecrets('', 'acme-salt'))->toBeNull();
        expect(SignedRequest::fromSecrets('acme-key', 'put your unique phrase here'))->toBeNull();
        expect(SignedRequest::fromSecrets(42, 'acme-salt'))->toBeNull();
    });
});

describe('RequestTracer::beginSigned', function () {
    /**
     * Run a snippet in a PHP process with the autoloader, where the salts are constants,
     * and hand back what it printed. Constants cannot be removed, so not in this process.
     */
    function signedInProcess(string $snippet): string
    {
        $monorepo = dirname(__DIR__, 5) . '/vendor/autoload.php';
        $standalone = dirname(__DIR__, 3) . '/vendor/autoload.php';
        $autoload = file_exists($monorepo) ? $monorepo : $standalone;
        $script = sprintf(
            'require %s; define("AUTH_KEY", "acme-key"); define("AUTH_SALT", "acme-salt"); %s',
            var_export($autoload, true),
            $snippet,
        );

        $output = [];
        exec('php -r ' . escapeshellarg($script) . ' 2>&1', $output);

        return implode("\n", $output);
    }

    it('gives a request with a valid signature its id, and marks it as signed', function () {
        $output = signedInProcess(<<<'PHP'
            use Studiometa\Foehn\Trace\RequestTrace;
            use Studiometa\Foehn\Trace\RequestTracer;
            use Studiometa\Foehn\Trace\SignedRequest;

            $header = SignedRequest::fromSalts()->header('GET', '/about/');
            $server = ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/about/', 'HTTP_X_FOEHN_SMOKE' => $header];
            $trace = new RequestTrace();
            $signed = RequestTracer::beginSigned($trace, $server);
            echo json_encode([$signed, $trace->isSigned(), $trace->id()]), "\n";

            $other = new RequestTrace();
            $wrong = RequestTracer::beginSigned($other, [...$server, 'REQUEST_URI' => '/contact/']);
            echo json_encode([$wrong, $other->isSigned(), $other->id()]);
            PHP);

        [$valid, $wrong] = array_map(
            static fn(string $line): mixed => json_decode($line, true),
            explode("\n", $output),
        );

        expect($valid[0])->toBeTrue();
        expect($valid[1])->toBeTrue();
        expect($valid[2])->toMatch('/^[0-9a-f]{6}$/');
        expect($wrong)->toBe([false, false, null]);
    });

    it('checks the header with the signer it is given', function () {
        $signer = new SignedRequest('a-test-key');
        $server = [
            'REQUEST_METHOD' => 'GET',
            'REQUEST_URI' => '/about/',
            'HTTP_X_FOEHN_SMOKE' => $signer->header('GET', '/about/'),
        ];
        $trace = new RequestTrace();

        expect(RequestTracer::beginSigned($trace, $server, $signer))->toBeTrue();
        expect($trace->isSigned())->toBeTrue();
        expect($trace->id())->toMatch('/^[0-9a-f]{6}$/');

        $other = new RequestTrace();

        expect(RequestTracer::beginSigned($other, $server, new SignedRequest('another-key')))->toBeFalse();
        expect($other->id())->toBeNull();
    });

    it('does nothing for a signed request when the salts are not defined', function () {
        $server = [
            'REQUEST_METHOD' => 'GET',
            'REQUEST_URI' => '/about/',
            'HTTP_X_FOEHN_SMOKE' => new SignedRequest('a-test-key')->header('GET', '/about/'),
        ];
        $trace = new RequestTrace();

        expect(RequestTracer::beginSigned($trace, $server))->toBeFalse();
        expect($trace->id())->toBeNull();
    });

    it('does nothing for a request without the header', function () {
        $trace = new RequestTrace();

        expect(RequestTracer::beginSigned($trace, ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/']))->toBeFalse();
        expect($trace->id())->toBeNull();
    });
});
