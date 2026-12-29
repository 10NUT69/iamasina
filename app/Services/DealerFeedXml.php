<?php

namespace App\Services;

use DOMDocument;
use DOMElement;

class DealerFeedXml
{
    private const RECORDS = [
        'data' => 'post',
        'vehicles' => 'vehicle',
        'inventory' => 'vehicle',
        'listings' => 'listing',
        'items' => 'item',
        'announcements' => 'announcement',
        'anunturi' => 'anunt',
        'cars' => 'car',
    ];

    private const WP_EXTRA_RECORD_NAMES = ['masina', 'autoturism', 'car', 'product'];

    public function parse(string $xml): array
    {
        $document = new DOMDocument();
        $document->resolveExternals = false;
        $document->substituteEntities = false;
        if (trim($xml) === '' || ! $document->loadXML($xml, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING) || $document->doctype !== null) {
            throw new DealerFeedException('Răspunsul trebuie să fie un document XML valid fără declarație DOCTYPE.');
        }

        $root = $document->documentElement;
        $rootName = strtolower($root->localName);
        $recordName = self::RECORDS[$rootName] ?? null;
        $recordType = null;
        $rows = [];
        $columns = [];
        $dealerSeen = false;

        foreach ($this->elements($root) as $record) {
            $name = strtolower($record->localName);
            // A cars/car envelope may contain a single flat dealer metadata block.
            if ($rootName === 'cars' && $name === 'dealer' && ! $dealerSeen) {
                foreach ($this->elements($record) as $field) {
                    if ($field->firstElementChild || in_array(strtolower($field->localName), ['car', 'vehicle', 'listing', 'item', 'post', 'product', 'masina', 'autoturism', 'anunt', 'announcement'], true)) {
                        throw new DealerFeedException('Metadatele dealerului nu pot conține anunțuri sau structuri imbricate.');
                    }
                }
                $dealerSeen = true;
                continue;
            }
            // Acceptă și formele istorice anunturi/post, anunturi/vehicle etc.
            if ($recordType === null && $rootName === 'anunturi' && in_array($name, self::RECORDS, true)) {
                $recordName = $name;
            }
            if ($recordName === null && $rootName !== 'html'
                && (in_array($name, self::RECORDS, true) || in_array($name, self::WP_EXTRA_RECORD_NAMES, true))) {
                $recordName = $name;
            }
            $type = [$record->namespaceURI, $record->localName];
            $recordType ??= $type;
            if ($name !== $recordName || $type !== $recordType || (! $record->firstElementChild && ! $record->hasAttributes())) {
                throw new DealerFeedException('Feedul WordPress universal așteaptă o listă XML de anunțuri cu aceeași structură la primul nivel.');
            }

            $row = [];
            $this->fields($record, '', $row);
            $rows[] = $row;
            $columns += array_fill_keys(array_keys($row), true);
        }

        if ($recordName === null) {
            throw new DealerFeedException('Nu a fost recunoscută lista de anunțuri din XML.');
        }
        if ($rootName === 'cars' && $root->hasAttribute('count')
            && $root->getAttribute('count') !== (string) count($rows)) {
            throw new DealerFeedException('Numărul de anunțuri din XML diferă de totalul declarat.');
        }

        $availableColumns = array_keys($columns);
        sort($availableColumns, SORT_NATURAL | SORT_FLAG_CASE);

        return [$rows, $availableColumns, $root->tagName.' → '.($recordType[1] ?? $recordName)];
    }

    private function elements(DOMElement $node): \Generator
    {
        foreach ($node->childNodes as $child) {
            if ($child instanceof DOMElement) {
                yield $child;
            }
        }
    }

    private function fields(DOMElement $node, string $prefix, array &$row): void
    {
        foreach ($node->attributes as $attribute) {
            $this->append($row, $prefix.'@'.$attribute->nodeName, trim($attribute->nodeValue));
        }

        foreach ($this->elements($node) as $element) {
            $path = $prefix.$element->tagName;
            if ($element->firstElementChild || $element->hasAttributes()) {
                $this->fields($element, $path.'/', $row);
            }
            if (! $element->firstElementChild) {
                $this->append($row, $path, trim($element->textContent));
            }
        }
    }

    private function append(array &$row, string $path, string $value): void
    {
        if (mb_strlen($path) > 255) {
            return;
        }

        if (! isset($row[$path])) {
            $row[$path] = $value;

            return;
        }
        if (! is_array($row[$path])) {
            $row[$path] = [$row[$path]];
        }
        $row[$path][] = $value;
    }
}
