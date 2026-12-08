<?php

declare(strict_types=1);

use Aws\MockHandler;
use Aws\Result;
use Aws\S3\S3Client;
use League\Flysystem\Filesystem;
use League\Flysystem\Local\LocalFilesystemAdapter;
use Studiometa\Foehn\Config\ProxyCacheConfig;
use Studiometa\Foehn\Contracts\ImageTransformer;
use Studiometa\Foehn\Helpers\UploadsBucket;
use Studiometa\Foehn\Images\GlideConfig;
use Studiometa\Foehn\Images\GlideTransformer;
use Studiometa\Foehn\Images\NullTransformer;
use Studiometa\Foehn\ProxyCache\UploadsProxyCache;

describe('NullTransformer', function () {
    // The default changes nothing: a template written against the interface renders
    // correctly on a project that transforms no images at all.
    it('returns the URL untouched', function () {
        expect(new NullTransformer()->url('http://example.com/a.jpg', ['w' => 400]))->toBe('http://example.com/a.jpg');
    });

    it('implements the contract', function () {
        expect(new NullTransformer())->toBeInstanceOf(ImageTransformer::class);
    });

    it('supports no type', function () {
        expect(new NullTransformer()->supports('image/jpeg'))->toBeFalse();
    });
});

describe('GlideTransformer', function () {
    $media = 'http://example.com/wp-content/uploads/2016/06/photo.jpg';

    afterEach(function () {
        wp_stub_reset();
    });

    it('supports JPEG, PNG and WebP', function () {
        $transformer = new GlideTransformer(new GlideConfig());

        expect($transformer->supports('image/jpeg'))->toBeTrue();
        expect($transformer->supports('image/png'))->toBeTrue();
        expect($transformer->supports('image/webp'))->toBeTrue();
    });

    // Glide cannot read an SVG, and keeps only the first frame of a GIF.
    it('does not support SVG, GIF or an unknown type', function () {
        $transformer = new GlideTransformer(new GlideConfig());

        expect($transformer->supports('image/svg+xml'))->toBeFalse();
        expect($transformer->supports('image/gif'))->toBeFalse();
        expect($transformer->supports(''))->toBeFalse();
    });

    it('supports AVIF only when the driver can write it', function () {
        expect(new GlideTransformer(new GlideConfig())->supports('image/avif'))
            ->toBe(function_exists('imagecreatefromavif') && function_exists('imageavif'));
    });

    // WPML adds the language to home_url() on a page in a language that is not the
    // default. The route is at the root of the site: /en/_image/ is a 404.
    it('builds the URL without the language of a filtered home URL', function () use ($media) {
        $GLOBALS['wp_stub_options']['home'] = 'https://example.com';
        $GLOBALS['wp_stub_home_url'] = 'https://example.com/en';

        expect(new GlideTransformer(new GlideConfig())->url($media, ['w' => 600]))
            ->toStartWith('https://example.com/_image/2016/06/photo.jpg?');
    });

    it('keeps the path of a site in a subdirectory', function () use ($media) {
        $GLOBALS['wp_stub_options']['home'] = 'https://example.com/site';
        $GLOBALS['wp_stub_home_url'] = 'https://example.com/site/en/';

        expect(new GlideTransformer(new GlideConfig())->url($media, ['w' => 600]))
            ->toStartWith('https://example.com/site/_image/2016/06/photo.jpg?');
    });

    // With a domain for each language, the page links to its own host.
    it('builds the URL on the host of the language', function () use ($media) {
        $GLOBALS['wp_stub_options']['home'] = 'https://example.com';
        $GLOBALS['wp_stub_home_url'] = 'https://example.de:8443';

        expect(new GlideTransformer(new GlideConfig())->url($media, ['w' => 600]))
            ->toStartWith('https://example.de:8443/_image/2016/06/photo.jpg?');
    });

    // Polylang adds the language only to the URL of the home page, so the host of the
    // language comes from its own API.
    it('builds the URL without the language of the Polylang home URL', function () use ($media) {
        $GLOBALS['pll_stub_languages'] = ['en' => 'English', 'fr' => 'Français'];
        $GLOBALS['pll_stub_current'] = 'fr';
        $GLOBALS['wp_stub_options']['home'] = 'http://example.com';

        expect(new GlideTransformer(new GlideConfig())->url($media, ['w' => 600]))
            ->toStartWith('http://example.com/_image/2016/06/photo.jpg?');
    });

    it('builds the URL on the domain of the Polylang language', function () use ($media) {
        $GLOBALS['pll_stub_languages'] = ['en' => 'English', 'fr' => 'Français'];
        $GLOBALS['pll_stub_current'] = 'fr';
        $GLOBALS['wp_stub_options']['home'] = 'http://example.com';
        // The stub of pll_home_url() reads home_url(): this is the domain of French.
        $GLOBALS['wp_stub_home_url'] = 'https://example.fr';

        expect(new GlideTransformer(new GlideConfig())->url($media, ['w' => 600]))
            ->toStartWith('https://example.fr/_image/2016/06/photo.jpg?');
    });

    it('builds a URL for the route', function () use ($media) {
        $url = new GlideTransformer(new GlideConfig())->url($media, ['w' => 600, 'h' => 400, 'fit' => 'crop']);

        expect($url)->toContain('/_image/2016/06/photo.jpg')->toContain('w=600')->toContain('fit=crop');
    });

    // No secret is involved, which is the whole point: a browser can build one of
    // these too. What stands in for a signature is that the parameters are bounded.
    it('carries no signature', function () use ($media) {
        expect(new GlideTransformer(new GlideConfig())->url($media, ['w' => 600]))->not->toContain('s=');
    });

    // Two templates asking for the same crop should emit the same string, so a CDN
    // and a browser cache see one image rather than several.
    it('produces the same URL whatever the parameter order', function () use ($media) {
        $transformer = new GlideTransformer(new GlideConfig());

        expect($transformer->url($media, ['w' => 600, 'h' => 400]))
            ->toBe($transformer->url($media, ['h' => 400, 'w' => 600]));
    });

    // A template may write any number; the URL it gets back is on the grid. Without
    // this the template is where you find out the grid exists, by way of a 400.
    it('snaps a size onto the grid', function () use ($media) {
        expect(new GlideTransformer(new GlideConfig())->url($media, ['w' => 601]))->toContain('w=700');
    });

    it('drops a parameter that is not part of a transform', function () use ($media) {
        // `q` especially: quality is a decision about the site, and every value it
        // could take multiplies the cache.
        $url = new GlideTransformer(new GlideConfig())->url($media, ['w' => 600, 'q' => 30, 'blur' => 90]);

        expect($url)->not->toContain('q=30')->not->toContain('blur');
    });

    it('lets an image from outside this site\'s media through', function () {
        $ailleurs = 'https://ailleurs.test/photo.jpg';

        expect(new GlideTransformer(new GlideConfig())->url($ailleurs, ['w' => 400]))->toBe($ailleurs);
    });

    it('lets a URL with no transform asked for through', function () use ($media) {
        expect(new GlideTransformer(new GlideConfig())->url($media, []))->toBe($media);
    });

    // A URL the route would refuse is a broken image on the page. Handing back the
    // source is a heavier page; handing back a 400 is a hole in the layout.
    it('returns the source rather than a URL the route would refuse', function () use ($media) {
        $transformer = new GlideTransformer(new GlideConfig());

        expect($transformer->url($media, ['w' => 99999]))->toBe($media);
        expect($transformer->url($media, ['w' => 600, 'fit' => 'stretch']))->toBe($media);
    });

    // A `..` in a path that reaches the filesystem is how a transformer becomes a
    // way to read what it was never pointed at.
    it('refuses a path that climbs out of the media', function () {
        $remonte = 'http://example.com/wp-content/uploads/../../wp-config.php';

        expect(new GlideTransformer(new GlideConfig())->url($remonte, ['w' => 100]))->toBe($remonte);
    });
});

/**
 * A cache on local disk that notes, when a directory is deleted, whether the nginx
 * cache file is still there.
 */
final class OrderSpyAdapter extends LocalFilesystemAdapter
{
    /** @var list<bool> */
    public array $nginxFileOnDelete = [];

    public function __construct(
        string $location,
        private readonly string $nginxFile,
    ) {
        parent::__construct($location);
    }

    public function deleteDirectory(string $path): void
    {
        $this->nginxFileOnDelete[] = file_exists($this->nginxFile);

        parent::deleteDirectory($path);
    }
}

describe('GlideTransformer::forget', function () {
    $media = 'http://example.com/wp-content/uploads/2016/06/photo.jpg';

    beforeEach(function () {
        $this->root = sys_get_temp_dir() . '/foehn-glide-forget-' . uniqid();
        $this->zone = $this->root . '/nginx';
        mkdir($this->root . '/glide/2016/06/photo.jpg', 0o777, true);
        file_put_contents($this->root . '/glide/2016/06/photo.jpg/600x400-crop-webp', 'image');
        file_put_contents($this->root . '/glide/2016/06/photo.jpg/1200x--max-avif', 'image');

        // The bucket that nginx reads. The cache filesystem itself is on local disk.
        pageCacheBucketEnv(['S3_UPLOADS_BUCKET' => 'site', 'S3_UPLOADS_ENDPOINT' => 'https://fly.storage.tigris.dev']);

        $this->crop = proxyCacheEntry(
            $this->zone,
            'site.fly.storage.tigris.dev/cache/glide/2016/06/photo.jpg/600x400-crop-webp',
        );
        $this->avif = proxyCacheEntry(
            $this->zone,
            'site.fly.storage.tigris.dev/cache/glide/2016/06/photo.jpg/1200x--max-avif',
        );
        $this->other = proxyCacheEntry($this->zone, 'site.fly.storage.tigris.dev/cache/glide/2016/06/other.jpg/600x--');

        $this->adapter = new OrderSpyAdapter($this->root . '/glide', $this->crop);
        $this->config = new GlideConfig();
        new ReflectionProperty(GlideConfig::class, 'cache')->setValue($this->config, new Filesystem($this->adapter));
    });

    afterEach(function () {
        pageCacheBucketEnv();
        removeTestDirectory($this->root);
    });

    // A purge before the delete in the bucket lets a request put the old transform
    // back in the nginx cache for 30 days.
    it('deletes the transforms in the bucket first, then purges them from nginx', function () use ($media) {
        $proxyCache = new UploadsProxyCache(new ProxyCacheConfig(directory: $this->zone));

        new GlideTransformer($this->config, $proxyCache)->forget($media);

        expect($this->adapter->nginxFileOnDelete)->toBe([true]);
        expect(is_dir($this->root . '/glide/2016/06/photo.jpg'))->toBeFalse();
        expect(file_exists($this->crop))->toBeFalse();
        expect(file_exists($this->avif))->toBeFalse();
        expect(file_exists($this->other))->toBeTrue();
    });

    it('purges nothing without a proxy cache directory', function () use ($media) {
        new GlideTransformer($this->config)->forget($media);

        expect(is_dir($this->root . '/glide/2016/06/photo.jpg'))->toBeFalse();
        expect(file_exists($this->crop))->toBeTrue();
    });
});

describe('GlideConfig::normalise', function () {
    $config = new GlideConfig();

    it('keeps a transform that is on the grid', function () use ($config) {
        expect($config->normalise(['w' => '600', 'h' => '400', 'fit' => 'crop', 'fm' => 'webp']))->toBe([
            'w' => '600',
            'h' => '400',
            'fit' => 'crop',
            'fm' => 'webp',
        ]);
    });

    // The bound on the cache. Without it `?w=601` is a different file from `?w=600`
    // and the number an image can have is the number of integers.
    it('snaps a size up to the step', function () use ($config) {
        expect($config->normalise(['w' => '601']))->toBe(['w' => '700']);
        expect($config->normalise(['w' => '600']))->toBe(['w' => '600']);
    });

    it('refuses a size past the maximum', function () use ($config) {
        expect($config->normalise(['w' => '2600']))->toBe(['w' => '2600']);
        expect($config->normalise(['w' => '2601']))->toBeNull();
        expect($config->normalise(['w' => '99999']))->toBeNull();
    });

    // `{{ image_url(image, { h: (600 * ratio)|round }) }}` hands over a float,
    // because that is what Twig's `round` returns. Refusing it made every image in
    // the demo fall back to its source URL — right for an impossible transform,
    // and silent, which is how a page rendered perfectly with no transforms in it.
    it('accepts a size that arrived as a float', function () use ($config) {
        expect($config->normalise(['w' => 600.0]))->toBe(['w' => '600']);
        expect($config->normalise(['h' => 799.6]))->toBe(['h' => '800']);
    });

    it('refuses a size that is not one', function () use ($config) {
        expect($config->normalise(['w' => NAN]))->toBeNull();
        expect($config->normalise(['w' => INF]))->toBeNull();
        expect($config->normalise(['w' => '-1']))->toBeNull();
        expect($config->normalise(['w' => '0']))->toBeNull();
        expect($config->normalise(['w' => '1e9']))->toBeNull();
        expect($config->normalise(['w' => '600; rm -rf']))->toBeNull();
    });

    it('refuses a fit or a format it does not serve', function () use ($config) {
        expect($config->normalise(['w' => '600', 'fit' => 'stretch']))->toBeNull();
        expect($config->normalise(['w' => '600', 'fm' => 'gif']))->toBeNull();
    });

    // This is the one that matters. `Server::getAllParams()` ends with
    // `array_merge($all, $params)`, so a key that reaches Glide overrides anything
    // configured here — an unknown parameter is not ignored, it wins.
    it('drops every parameter that is not part of a transform', function () use ($config) {
        expect($config->normalise(['w' => '600', 'q' => '100', 'blur' => '100', 'p' => 'x', 's' => 'y']))->toBe([
            'w' => '600',
        ]);
    });

    it('refuses a request that asks for no dimension at all', function () use ($config) {
        expect($config->normalise([]))->toBeNull();
        expect($config->normalise(['fit' => 'crop']))->toBeNull();
    });

    // A shape rather than a value: `?w[]=1` arrives as an array and every string
    // function downstream would take it badly.
    it('refuses a parameter that is not a scalar', function () use ($config) {
        expect($config->normalise(['w' => ['600']]))->toBeNull();
    });
});

describe('GlideConfig::cachePath', function () {
    // The invariant the webserver rule stands on: nginx assembles this path out of
    // named arguments, so if PHP ever wrote it elsewhere every hit would silently
    // miss and boot WordPress, with the pages still looking perfectly correct.
    it('spells the transform into the path', function () {
        expect(GlideConfig::cachePath('2016/06/photo.jpg', [
            'w' => '600',
            'h' => '400',
            'fit' => 'crop',
            'fm' => 'webp',
        ]))
            ->toBe('2016/06/photo.jpg/600x400-crop-webp');
    });

    it('leaves a slot empty for a parameter that was not given', function () {
        expect(GlideConfig::cachePath('a.jpg', ['w' => '600']))->toBe('a.jpg/600x--');
    });

    // Named arguments, not the raw query string — otherwise the same transform
    // written in another order is a second copy of the same file.
    it('is the same path whatever the parameter order', function () {
        expect(GlideConfig::cachePath('a.jpg', ['h' => '400', 'w' => '600']))
            ->toBe(GlideConfig::cachePath('a.jpg', ['w' => '600', 'h' => '400']));
    });

    // The path reaches a filesystem, so a separator in a slot is a way out of the
    // directory. `normalise()` refuses these first; this is the second lock.
    it('keeps a slot from becoming a path', function () {
        expect(GlideConfig::cachePath('a.jpg', ['w' => '../../etc/passwd']))->not->toContain('/etc/');
        expect(GlideConfig::cachePath('a.jpg', ['fit' => 'a/b']))->not->toContain('a/b');
    });

    // Asking the Server rather than the static method, because the wiring between
    // them is the fragile part: Glide rebinds the callable onto itself, and
    // `Closure::bind()` returns null for a static closure or one made from a
    // method. Glide reads that as "Invalid cache path callable" and every image
    // 404s — with nothing else in this file noticing, since none of it builds a
    // Server. A linter that adds `static` there is enough to cause it.
    it('is the path the Glide server actually uses', function () {
        $uploads = sys_get_temp_dir() . '/foehn-glide-' . getmypid();
        @mkdir($uploads . '/2016/06', 0o777, true);
        file_put_contents($uploads . '/2016/06/photo.jpg', 'not really a jpeg');

        $GLOBALS['wp_stub_upload_basedir'] = $uploads;

        try {
            $params = ['w' => '600', 'h' => '400', 'fit' => 'crop', 'fm' => 'webp'];

            expect(
                new GlideConfig()
                    ->server()
                    ->getCachePath('2016/06/photo.jpg', $params),
            )
                ->toBe(GlideConfig::cachePath('2016/06/photo.jpg', $params));
        } finally {
            unset($GLOBALS['wp_stub_upload_basedir']);
            // Recursively, because building the Server creates the cache directory
            // as a side effect — and `rmdir` on a directory that is not empty is a
            // warning, which this suite fails on.
            exec('rm -rf ' . escapeshellarg($uploads));
        }
    });
});

describe('GlideConfig cache visibility', function () {
    // A client that answers every call and keeps the last command, so the test sees
    // the ACL each write sends to the bucket.
    $client = static function (MockHandler $handler): S3Client {
        return new S3Client([
            'version' => 'latest',
            'region' => 'us-east-1',
            'credentials' => ['key' => 'key', 'secret' => 'secret'],
            'handler' => $handler,
        ]);
    };

    // nginx reads the bucket anonymously. A private result is a 403, and each hit
    // then boots WordPress to stream a file that already exists.
    it('writes a result in a bucket as public-read, like the uploads', function () use ($client) {
        $handler = new MockHandler([new Result([])]);

        GlideConfig::bucketCache($client($handler), 'media', 'public-read')->write('a.jpg/600x--', 'image');

        $command = $handler->getLastCommand();

        expect($command->getName())->toBe('PutObject');
        expect($command['Key'])->toBe('cache/glide/a.jpg/600x--');
        expect($command['ACL'])->toBe('public-read');
    });

    // A bucket with Block Public Access refuses a public-read write, and a site with
    // such a bucket sets S3_UPLOADS_OBJECT_ACL for its uploads already.
    it('writes a result private when the uploads are not public-read', function () use ($client) {
        $handler = new MockHandler([new Result([])]);

        GlideConfig::bucketCache($client($handler), 'media', 'private')->write('a.jpg/600x--', 'image');

        expect($handler->getLastCommand()['ACL'])->toBe('private');
    });

    it('takes the ACL of s3-uploads, public-read by default', function () {
        // The suite defines no S3_UPLOADS_OBJECT_ACL, as on a site that does not set it.
        expect(UploadsBucket::objectAcl())->toBe('public-read');
    });

    // In a process of their own: a constant, once defined, stays for the suite.
    it('takes S3_UPLOADS_OBJECT_ACL when the site sets it', function () {
        $result = runInOwnProcess(<<<'PHP'
            define('S3_UPLOADS_OBJECT_ACL', 'private');
            echo Studiometa\Foehn\Helpers\UploadsBucket::objectAcl();
            PHP);

        expect($result['status'])->toBe(0, $result['output']);
        expect($result['output'])->toBe('private');
    });

    it('writes the results to the bucket of the uploads, with their ACL', function () {
        $result = runInOwnProcess(<<<'PHP'
            define('S3_UPLOADS_BUCKET', 'media');
            define('S3_UPLOADS_OBJECT_ACL', 'private');
            $handler = new Aws\MockHandler([new Aws\Result([])]);
            add_filter('s3_uploads_s3_client_params', static fn(array $params): array => [
                ...$params,
                'credentials' => ['key' => 'key', 'secret' => 'secret'],
                'handler' => $handler,
            ]);
            new Studiometa\Foehn\Images\GlideConfig()->cacheFilesystem()->write('a.jpg/600x--', 'image');
            $command = $handler->getLastCommand();
            echo json_encode([$command['Bucket'], $command['Key'], $command['ACL']]);
            PHP);

        expect($result['status'])->toBe(0, $result['output']);
        expect(json_decode($result['output'], true))->toBe(['media', 'cache/glide/a.jpg/600x--', 'private']);
    });

    // On local disk the cache does not force a visibility: the file gets the same
    // permissions as any other file PHP writes there.
    it('does not change a cache on local disk', function () {
        $uploads = sys_get_temp_dir() . '/foehn-glide-local-' . getmypid();
        @mkdir($uploads, 0o777, true);

        $GLOBALS['wp_stub_upload_basedir'] = $uploads;

        try {
            new GlideConfig()
                ->cacheFilesystem()
                ->write('a.jpg/600x--', 'image');
            file_put_contents($uploads . '/reference', 'image');

            expect(fileperms($uploads . '/cache/glide/a.jpg/600x--') & 0o777)
                ->toBe(fileperms($uploads . '/reference') & 0o777);
        } finally {
            unset($GLOBALS['wp_stub_upload_basedir']);
            exec('rm -rf ' . escapeshellarg($uploads));
        }
    });
});
