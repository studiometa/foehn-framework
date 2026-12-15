<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Acf\Layouts;

use Studiometa\Foehn\Attributes\AsAcfBlock;
use Studiometa\Foehn\Attributes\AsAcfLayout;
use Studiometa\Foehn\Blocks\AcfBlockFields;
use Studiometa\Foehn\Blocks\AcfBlockRenderer;
use Studiometa\Foehn\Config\AcfConfig;
use Studiometa\Foehn\Config\FoehnConfig;
use Studiometa\Foehn\Contracts\AcfBlockInterface;
use Studiometa\Foehn\Contracts\AcfLayoutInterface;
use Studiometa\Foehn\Contracts\Arrayable;
use Studiometa\Foehn\Contracts\ViewEngineInterface;
use Tempest\Container\Singleton;

use function Tempest\Container\get;

/**
 * Renders the rows of a flexible content field, layout by layout.
 *
 * Each row gives its layout name in `acf_fc_layout`. `AcfLayoutRegistry` gives the
 * class of that name:
 *
 * - an #[AsAcfLayout] class composes the values of the row with `compose()`, and its
 *   template renders them, with the `layout` keys added;
 * - an #[AsAcfBlock] class renders the row as it renders the block, through
 *   `AcfBlockRenderer`: same `compose()`, same keys, same `render()`.
 *
 * A row with no class is skipped, with a notice when `FoehnConfig::debug` is on.
 *
 * One instance per container, so that the IDs of the rows stay unique on a page
 * when Timber renders with more than one Twig environment.
 */
#[Singleton]
final class AcfFlexibleRenderer
{
    /** The number of rows rendered, for the IDs of the rows. */
    private int $count = 0;

    public function __construct(
        private readonly AcfLayoutRegistry $registry,
        private readonly ViewEngineInterface $view,
        private readonly AcfBlockRenderer $blocks,
        private readonly ?AcfConfig $config = null,
        private readonly ?FoehnConfig $foehnConfig = null,
    ) {}

    /**
     * Read a flexible content field and render its rows.
     *
     * The values have the transforms of the fields of a block: see AcfBlockFields.
     *
     * @param string $name The field name
     * @param int|string $objectId A post ID, `term_<id>`, `user_<id>` or `option`
     */
    public function renderField(string $name, int|string $objectId): string
    {
        $rows = new AcfBlockFields($this->config->transformFields ?? true)->field($name, $objectId);

        return is_iterable($rows) ? $this->render($rows) : '';
    }

    /**
     * Render the rows of a flexible content field.
     *
     * @param iterable<mixed> $rows The value of the field, as `get_field()` gives it
     */
    public function render(iterable $rows): string
    {
        $html = '';
        $index = 0;

        foreach ($rows as $row) {
            if (!is_array($row) || !is_string($row['acf_fc_layout'] ?? null)) {
                continue;
            }

            $html .= $this->renderRow($row['acf_fc_layout'], $index++, $row);
        }

        return $html;
    }

    /**
     * @param array<array-key, mixed> $row
     */
    private function renderRow(string $name, int $index, array $row): string
    {
        $registered = $this->registry->get($name);

        if ($registered === null) {
            $this->reportUnknownLayout($name);

            return '';
        }

        unset($row['acf_fc_layout']);

        /** @var array<string, mixed> $fields */
        $fields = $row;
        $layout = ['name' => $name, 'index' => $index, 'id' => 'layout-' . ++$this->count];
        $attribute = $registered['attribute'];
        $instance = get($registered['className']);

        if ($attribute instanceof AsAcfBlock && $instance instanceof AcfBlockInterface) {
            return $this->blocks->renderFields($instance, $this->blockData($attribute, $layout), $fields);
        }

        if ($attribute instanceof AsAcfLayout && $instance instanceof AcfLayoutInterface) {
            return $this->renderLayout($attribute, $instance, $layout, $fields);
        }

        return '';
    }

    /**
     * @param array{name: string, index: int, id: string} $layout
     * @param array<string, mixed> $fields
     */
    private function renderLayout(
        AsAcfLayout $attribute,
        AcfLayoutInterface $instance,
        array $layout,
        array $fields,
    ): string {
        $context = $instance->compose($layout, $fields);

        if ($context instanceof Arrayable) {
            $context = $context->toArray();
        }

        return $this->view->render($attribute->getTemplate(), array_merge($context, [
            'layout' => $layout,
            'layout_id' => $layout['id'],
            'layout_name' => $layout['name'],
            'layout_index' => $layout['index'],
        ]));
    }

    /**
     * The block array a block gets when it renders a row, in place of the one of ACF.
     *
     * @param array{name: string, index: int, id: string} $layout
     * @return array<string, mixed>
     */
    private function blockData(AsAcfBlock $attribute, array $layout): array
    {
        return [
            'id' => $layout['id'],
            'name' => $attribute->getFullName(),
            'data' => [],
            'mode' => 'preview',
            'align' => '',
            'anchor' => '',
            'className' => '',
            'layout' => $layout,
        ];
    }

    private function reportUnknownLayout(string $name): void
    {
        if ($this->foehnConfig === null || !$this->foehnConfig->isDebugEnabled()) {
            return;
        }

        trigger_error(
            sprintf(
                '[Foehn] flexible() skips a row with the layout "%s": no #[AsAcfLayout] or #[AsAcfBlock] class has this name.',
                $name,
            ),
            E_USER_NOTICE,
        );
    }
}
