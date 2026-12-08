<?php

declare(strict_types=1);

use Studiometa\Foehn\Config\ProxyCacheConfig;
use Studiometa\Foehn\ProxyCache\DeletedMediaPurge;
use Studiometa\Foehn\ProxyCache\UploadsProxyCache;

describe('DeletedMediaPurge', function () {
    beforeEach(function () {
        wp_stub_reset();
        $this->root = sys_get_temp_dir() . '/foehn-proxy-cache-' . uniqid();
        mkdir($this->root, 0o777, true);
        pageCacheBucketEnv(['S3_UPLOADS_BUCKET' => 'site', 'S3_UPLOADS_ENDPOINT' => 'https://fly.storage.tigris.dev']);

        $GLOBALS['wp_stub_post_meta'][7] = [
            '_wp_attached_file' => '2026/11/photo-scaled.jpg',
            '_wp_attachment_backup_sizes' => ['full-orig' => ['file' => 'photo-e1733567890.jpg']],
        ];
        $GLOBALS['wp_stub_attachments'][7] = [
            'meta' => [
                'file' => '2026/11/photo-scaled.jpg',
                'original_image' => 'photo.jpg',
                'sizes' => [
                    'thumbnail' => ['file' => 'photo-150x150.jpg'],
                    'medium' => ['file' => 'photo-300x200.jpg'],
                ],
            ],
        ];
    });

    afterEach(function () {
        pageCacheBucketEnv();
        removeTestDirectory($this->root);
    });

    it('lists each file WordPress deletes with the attachment', function () {
        expect(DeletedMediaPurge::objectKeys(7))->toBe([
            'uploads/2026/11/photo-scaled.jpg',
            'uploads/2026/11/photo.jpg',
            'uploads/2026/11/photo-150x150.jpg',
            'uploads/2026/11/photo-300x200.jpg',
            'uploads/2026/11/photo-e1733567890.jpg',
        ]);
    });

    it('lists the attached file of an attachment with no metadata, such as a PDF', function () {
        $GLOBALS['wp_stub_post_meta'][8] = ['_wp_attached_file' => '2026/11/brochure.pdf'];

        expect(DeletedMediaPurge::objectKeys(8))->toBe(['uploads/2026/11/brochure.pdf']);
    });

    it('lists nothing for an attachment without a file', function () {
        expect(DeletedMediaPurge::objectKeys(404))->toBe([]);
    });

    // WordPress deletes the files after `delete_attachment`. A purge before that lets a
    // request put the old file back in the cache for 30 days.
    it('purges at shutdown, not on delete_attachment', function () {
        $file = proxyCacheEntry($this->root, 'site.fly.storage.tigris.dev/uploads/2026/11/photo-300x200.jpg');
        $purge = new DeletedMediaPurge(new UploadsProxyCache(new ProxyCacheConfig(directory: $this->root)));

        $purge->collect(7);

        expect(file_exists($file))->toBeTrue();

        $shutdown = wp_stub_get_calls('add_action');

        expect($shutdown)->toHaveCount(1);
        expect($shutdown[0]['args']['hook'])->toBe('shutdown');

        $shutdown[0]['args']['callback']();

        expect(file_exists($file))->toBeFalse();
    });

    it('registers one shutdown purge for several deletes', function () {
        $GLOBALS['wp_stub_post_meta'][8] = ['_wp_attached_file' => '2026/11/brochure.pdf'];
        $purge = new DeletedMediaPurge(new UploadsProxyCache(new ProxyCacheConfig(directory: $this->root)));

        $purge->collect(7);
        $purge->collect(8);

        expect(wp_stub_get_calls('add_action'))->toHaveCount(1);
    });

    it('listens on delete_attachment', function () {
        new DeletedMediaPurge(new UploadsProxyCache(new ProxyCacheConfig(directory: $this->root)))->register();

        expect(array_column(array_column(wp_stub_get_calls('add_action'), 'args'), 'hook'))->toBe([
            'delete_attachment',
        ]);
    });
});
