<?php

declare(strict_types=1);

use StoutLogic\AcfBuilder\FieldsBuilder;
use Studiometa\Foehn\Acf\Layouts\AcfFlexibleRenderer;
use Studiometa\Foehn\Acf\Layouts\AcfLayoutRegistry;
use Studiometa\Foehn\Attributes\AsAcfBlock;
use Studiometa\Foehn\Attributes\AsAcfLayout;
use Studiometa\Foehn\Blocks\AcfBlockRenderer;
use Studiometa\Foehn\Config\AcfConfig;
use Studiometa\Foehn\Config\FoehnConfig;
use Studiometa\Foehn\Contracts\AcfBlockInterface;
use Studiometa\Foehn\Contracts\ViewEngineInterface;
use Tests\Fixtures\AcfBlockFixture;
use Tests\Fixtures\AcfLayoutFixture;
use Tests\Fixtures\NestingAcfLayoutFixture;
use Timber\Integration\AcfIntegration;

/**
 * A view engine that prints the template and the context it renders, and keeps each call.
 */
function flexibleViewEngine(): ViewEngineInterface
{
    return new class implements ViewEngineInterface {
        /** @var list<array{template: string, context: array<string, mixed>}> */
        public array $renders = [];

        public function render(string $template, array|object $context = []): string
        {
            $this->renders[] = ['template' => $template, 'context' => (array) $context];

            return sprintf('[%s:%s]', $template, $context['text'] ?? '');
        }

        public function renderFirst(array $templates, array|object $context = []): string
        {
            return $this->render($templates[0] ?? '', $context);
        }

        public function exists(string $template): bool
        {
            return true;
        }

        public function share(string $key, mixed $value): void {}

        public function getShared(): array
        {
            return [];
        }
    };
}

/**
 * A renderer with the quote layout, the testimonial block and the columns layout registered.
 */
function flexibleRenderer(
    ViewEngineInterface $view,
    ?AcfConfig $config = null,
    ?FoehnConfig $foehnConfig = null,
): AcfFlexibleRenderer {
    $registry = new AcfLayoutRegistry();
    $registry->register(new AsAcfLayout(name: 'quote', title: 'Quote'), AcfLayoutFixture::class);
    $registry->register(new AsAcfBlock(name: 'testimonial', title: 'Testimonial'), AcfBlockFixture::class);
    $registry->register(
        new AsAcfLayout(name: 'columns', title: 'Columns', template: 'flexible/two-columns'),
        NestingAcfLayoutFixture::class,
    );

    return new AcfFlexibleRenderer($registry, $view, new AcfBlockRenderer($config), $config, $foehnConfig);
}

beforeEach(function () {
    wp_stub_reset();
    bootTestContainer();
});

afterEach(function () {
    tearDownTestContainer();
});

describe('AcfFlexibleRenderer', function () {
    it('renders each row with the template of its layout, in order', function () {
        $view = flexibleViewEngine();

        $html = flexibleRenderer($view)->render([
            ['acf_fc_layout' => 'quote', 'text' => 'first', 'source' => 'A'],
            ['acf_fc_layout' => 'quote', 'text' => 'second', 'source' => 'B'],
        ]);

        expect($html)->toBe('[flexible/quote:FIRST][flexible/quote:SECOND]');
    });

    it('gives the template what compose() returns, with the layout keys', function () {
        $view = flexibleViewEngine();

        flexibleRenderer($view)->render([
            ['acf_fc_layout' => 'quote', 'text' => 'first', 'source' => 'A'],
            ['acf_fc_layout' => 'quote', 'text' => 'second', 'source' => 'B'],
        ]);

        expect($view->renders[1]['context'])->toBe([
            'text' => 'SECOND',
            'source' => 'B',
            'layout' => ['name' => 'quote', 'index' => 1, 'id' => 'layout-2'],
            'layout_id' => 'layout-2',
            'layout_name' => 'quote',
            'layout_index' => 1,
        ]);
    });

    it('renders a row of an ACF block as the block renders', function () {
        $view = flexibleViewEngine();

        $html = flexibleRenderer($view)->render([['acf_fc_layout' => 'testimonial', 'quote' => 'Hello']]);

        expect($html)->toBe('<blockquote>Testimonial</blockquote>');
        expect($view->renders)->toBe([]);
    });

    it('gives an ACF block the fields of the row, a block array and the block keys', function () {
        $captured = [];
        $block = new class($captured) implements AcfBlockInterface {
            public function __construct(
                private array &$captured,
            ) {}

            public static function fields(): FieldsBuilder
            {
                return new FieldsBuilder('testimonial');
            }

            public function compose(array $block, array $fields): array
            {
                $this->captured['block'] = $block;
                $this->captured['fields'] = $fields;

                return $fields;
            }

            public function render(array $context, bool $isPreview = false): string
            {
                $this->captured['context'] = $context;
                $this->captured['isPreview'] = $isPreview;

                return '';
            }
        };
        bootTestContainer()->singleton(AcfBlockFixture::class, fn() => $block);

        flexibleRenderer(flexibleViewEngine())->render([['acf_fc_layout' => 'testimonial', 'quote' => 'Hello']]);

        expect($captured['fields'])->toBe(['quote' => 'Hello']);
        expect($captured['block']['name'])->toBe('acf/testimonial');
        expect($captured['block']['layout'])->toBe(['name' => 'testimonial', 'index' => 0, 'id' => 'layout-1']);
        expect($captured['isPreview'])->toBeFalse();
        expect($captured['context']['quote'])->toBe('Hello');
        expect($captured['context']['block_id'])->toBe('layout-1');
        expect($captured['context']['block_name'])->toBe('acf/testimonial');
        expect($captured['context']['block_class'])->toBe('wp-block-acf-testimonial');
        expect($captured['context']['is_preview'])->toBeFalse();
    });

    it('renders a flexible content field inside a layout with the rows of its fields', function () {
        $view = flexibleViewEngine();
        $renderer = flexibleRenderer($view);

        $renderer->render([[
            'acf_fc_layout' => 'columns',
            'items' => [['acf_fc_layout' => 'quote', 'text' => 'inner']],
        ]]);

        $items = $view->renders[0]['context']['items'];

        expect($view->renders[0]['template'])->toBe('flexible/two-columns');
        expect($renderer->render($items))->toBe('[flexible/quote:INNER]');
    });

    it('skips rows with no class, and values that are not rows', function () {
        $html = flexibleRenderer(flexibleViewEngine())->render([
            'quote',
            ['text' => 'no layout'],
            ['acf_fc_layout' => 'missing'],
            ['acf_fc_layout' => 'quote', 'text' => 'kept'],
        ]);

        expect($html)->toBe('[flexible/quote:KEPT]');
    });

    it('gives the index among the rows it renders', function () {
        $view = flexibleViewEngine();

        flexibleRenderer($view)->render([
            ['acf_fc_layout' => 'missing'],
            ['acf_fc_layout' => 'quote', 'text' => 'kept'],
        ]);

        expect($view->renders[0]['context']['layout_index'])->toBe(1);
    });

    it('reports a row with no class when debug is on', function () {
        $notices = [];
        set_error_handler(function (int $level, string $message) use (&$notices): bool {
            $notices[] = $message;

            return true;
        });

        try {
            flexibleRenderer(flexibleViewEngine(), foehnConfig: new FoehnConfig(debug: true))->render([[
                'acf_fc_layout' => 'missing',
            ]]);
            flexibleRenderer(flexibleViewEngine())->render([['acf_fc_layout' => 'missing']]);
        } finally {
            restore_error_handler();
        }

        expect($notices)->toHaveCount(1);
        expect($notices[0])->toContain('layout "missing"');
    });
});

describe('AcfFlexibleRenderer::renderField()', function () {
    it('reads the field with get_field() for the object', function () {
        $GLOBALS['wp_stub_acf_fields'][12]['sections'] = [['acf_fc_layout' => 'quote', 'text' => 'from post']];

        $html = flexibleRenderer(flexibleViewEngine())->renderField('sections', 12);

        expect($html)->toBe('[flexible/quote:FROM POST]');
        expect(wp_stub_get_calls('get_field'))->toBe([
            ['function' => 'get_field', 'args' => ['selector' => 'sections', 'postId' => 12, 'formatValue' => true]],
        ]);
    });

    it("swaps ACF's formatting for Timber's transforms while it reads the field", function () {
        $imageType = new acf_field();
        $GLOBALS['wp_stub_acf_field_types']['image'] = $imageType;
        $GLOBALS['wp_stub_acf_fields'][12]['sections'] = [];

        flexibleRenderer(flexibleViewEngine())->renderField('sections', 12);

        $calls = array_values(array_filter(
            $GLOBALS['wp_stub_calls'],
            fn(array $call) => (
                $call['function'] === 'get_field'
                || ($call['args']['hook'] ?? null) === 'acf/format_value/type=image'
            ),
        ));

        expect(array_map(fn(array $call) => [$call['function'], $call['args']['callback'] ?? null], $calls))->toBe([
            ['remove_filter', [$imageType, 'format_value']],
            ['add_filter', [AcfIntegration::class, 'transform_image']],
            ['get_field', null],
            ['remove_filter', [AcfIntegration::class, 'transform_image']],
            ['add_filter', [$imageType, 'format_value']],
        ]);
    });

    it('leaves the formatting of ACF when transformFields is off', function () {
        $GLOBALS['wp_stub_acf_field_types']['image'] = new acf_field();
        $GLOBALS['wp_stub_acf_fields']['option']['sections'] = [];

        flexibleRenderer(flexibleViewEngine(), new AcfConfig(transformFields: false))->renderField('sections', 'option');

        expect(wp_stub_get_calls('add_filter'))->toBe([]);
    });

    it('forgets the formatted values ACF cached for the object, and only for it', function () {
        $store = acf_get_store('values');
        $store->data = [
            '12:sections:formatted' => 'stale',
            '12:sections' => 'raw',
            '120:sections:formatted' => 'other post',
        ];
        $GLOBALS['wp_stub_acf_fields'][12]['sections'] = [];

        flexibleRenderer(flexibleViewEngine())->renderField('sections', 12);

        expect($store->data)->toBe(['12:sections' => 'raw', '120:sections:formatted' => 'other post']);
    });

    it('renders nothing when the field has no rows', function () {
        expect(flexibleRenderer(flexibleViewEngine())->renderField('sections', 99))->toBe('');
    });
});
