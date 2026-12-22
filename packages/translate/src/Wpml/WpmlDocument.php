<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Wpml;

use DOMComment;
use DOMDocument;
use DOMElement;
use DOMNode;
use InvalidArgumentException;

/**
 * The XML of `wpml-config.xml`: the DOM work of {@see WpmlConfig}.
 *
 * A section is an element of the root (`custom-fields`) that has entries. The entries of a section have a key: their
 * text, or one of their attributes.
 */
final class WpmlDocument
{
    /** The order of the sections. A section that is not in the list comes after them, in its own order. */
    private const array SECTIONS = [
        'admin-texts',
        'custom-fields',
        'custom-term-fields',
        'custom-fields-texts',
        'gutenberg-blocks',
        'custom-types',
        'taxonomies',
        'shortcodes',
    ];

    private DOMDocument $document;

    private DOMElement $root;

    /**
     * @param string|null $base The content of the hand-written base file, or null to start with an empty file.
     *
     * @throws InvalidArgumentException When the base file is not valid XML.
     */
    public function __construct(?string $base = null)
    {
        $this->document = $this->load($base);
        $this->root = $this->document->documentElement ?? throw new InvalidArgumentException(
            'The base file has no root element.',
        );
    }

    /**
     * Put the entries in a section, replace the ones of the base file that have the same key, and sort the section.
     *
     * @param array<string, array<string, mixed>> $items The entries by key. `action`, `translate` and `keys` are
     *        the attribute and the children of an entry.
     * @param 'text'|'name'|'type' $identity How an entry says its key: its text or an attribute.
     *
     * @return list<string> The warnings.
     */
    public function section(string $name, string $tag, array $items, string $identity): array
    {
        $section = null;

        foreach ($this->root->childNodes as $child) {
            if (!($child instanceof DOMElement && $child->tagName === $name)) {
                continue;
            }

            $section = $child;

            break;
        }

        if ($items === [] && $section === null) {
            return [];
        }

        if ($section === null) {
            $section = self::make($this->document, $name);
            $this->root->appendChild($section);
        }

        $warnings = [];

        foreach ($items as $key => $item) {
            foreach (iterator_to_array($section->childNodes) as $existing) {
                if (
                    !(
                        $existing instanceof DOMElement
                        && $existing->tagName === $tag
                        && self::identity($existing, $identity) === (string) $key
                    )
                ) {
                    continue;
                }

                $warnings[] = sprintf(
                    'The base file and the declarations both have "%s" in <%s>. The declaration is used.',
                    $key,
                    $name,
                );
                $section->removeChild($existing);
            }

            $section->appendChild($this->entry($tag, (string) $key, $item, $identity));
        }

        $entries = array_values(array_filter(
            iterator_to_array($section->childNodes),
            static fn(DOMNode $node): bool => $node instanceof DOMElement,
        ));

        // Only the entries of the section are sorted. A comment of the base file stays where it is, at the start.
        usort($entries, static fn(DOMElement $a, DOMElement $b): int => strcmp(
            self::identity($a, $identity),
            self::identity($b, $identity),
        ));

        foreach ($entries as $entry) {
            $section->appendChild($entry);
        }

        return $warnings;
    }

    /**
     * The content of the file, with the header, and the sections in the fixed order.
     */
    public function xml(string $header): string
    {
        $this->order();
        $this->document->insertBefore($this->document->createComment($header), $this->root);

        return (string) $this->document->saveXML();
    }

    private function load(?string $base): DOMDocument
    {
        $document = new DOMDocument('1.0', 'UTF-8');
        $document->preserveWhiteSpace = false;
        $document->formatOutput = true;

        if ($base === null || trim($base) === '') {
            $document->appendChild(self::make($document, 'wpml-config'));

            return $document;
        }

        $previous = libxml_use_internal_errors(true);
        $loaded = $document->loadXML($base);
        $errors = libxml_get_errors();
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if (!$loaded || $document->documentElement?->nodeName !== 'wpml-config') {
            throw new InvalidArgumentException(sprintf(
                'The base file is not a valid wpml-config.xml%s',
                $errors === [] ? ': its root element must be <wpml-config>.' : ': ' . trim($errors[0]->message),
            ));
        }

        // The header of the base file is replaced by the header of the generated file.
        foreach (iterator_to_array($document->childNodes) as $node) {
            if (!$node instanceof DOMComment) {
                continue;
            }

            $document->removeChild($node);
        }

        return $document;
    }

    /**
     * @param array<string, mixed> $item
     */
    private function entry(string $tag, string $key, array $item, string $identity): DOMElement
    {
        $entry = self::make($this->document, $tag);

        if ($identity === 'text') {
            $entry->setAttribute('action', (string) ($item['action'] ?? ''));
            $entry->appendChild($this->document->createTextNode($key));

            return $entry;
        }

        $entry->setAttribute($identity, $key);

        if (isset($item['translate'])) {
            $entry->setAttribute('translate', (string) $item['translate']);
        }

        foreach (is_array($item['keys'] ?? null) ? $item['keys'] : [] as $sub) {
            $child = self::make($this->document, 'key');
            $child->setAttribute('name', (string) $sub);
            $entry->appendChild($child);
        }

        return $entry;
    }

    private static function make(DOMDocument $document, string $name): DOMElement
    {
        return (
            $document->createElement($name)
            ?: throw new InvalidArgumentException(sprintf('<%s> is not a valid element name.', $name))
        );
    }

    private static function identity(DOMElement $element, string $identity): string
    {
        return $identity === 'text' ? trim($element->textContent) : $element->getAttribute($identity);
    }

    /**
     * Put the sections in the fixed order. A comment goes with the element that follows it.
     */
    private function order(): void
    {
        $units = [];
        $pending = [];

        foreach (iterator_to_array($this->root->childNodes) as $node) {
            if ($node instanceof DOMElement) {
                $units[] = [...$pending, $node];
                $pending = [];
            } else {
                $pending[] = $node;
            }
        }

        $rank = static function (array $unit): int {
            $element = end($unit);
            $position = $element instanceof DOMElement ? array_search($element->tagName, self::SECTIONS, true) : false;

            return $position === false ? count(self::SECTIONS) : $position;
        };

        // The index keeps the order of the base file for the sections that have the same rank.
        $indexed = array_map(
            static fn(array $unit, int $index): array => [$rank($unit), $index, $unit],
            $units,
            array_keys($units),
        );
        usort($indexed, static fn(array $a, array $b): int => [$a[0], $a[1]] <=> [$b[0], $b[1]]);

        foreach ($indexed as [, , $unit]) {
            foreach ($unit as $node) {
                $this->root->appendChild($node);
            }
        }

        foreach ($pending as $node) {
            $this->root->appendChild($node);
        }
    }
}
