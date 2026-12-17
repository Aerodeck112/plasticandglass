<?php

namespace App\Services\Media;

use DOMDocument;
use DOMElement;
use DOMNode;

/**
 * Allow-list based SVG sanitiser. Returns the cleaned markup, or null when the input is not a usable SVG
 * (callers must then reject the upload).
 *
 * Removed: DOCTYPE / entities (XXE, billion laughs), scripts, event handlers, foreignObject, animation elements,
 * embedded HTML, `<style>` blocks, external references (only same-document `#id` references and embedded raster
 * `data:image/(png|jpeg|gif|webp)` images are kept) and anything that is not on the element / attribute allow-lists.
 */
class SvgSanitizer
{
    public const MAX_BYTES = 2 * 1024 * 1024;

    public const ALLOWED_ELEMENTS = [
        'svg', 'g', 'defs', 'symbol', 'use', 'title', 'desc', 'metadata',
        'path', 'rect', 'circle', 'ellipse', 'line', 'polyline', 'polygon',
        'text', 'tspan', 'textpath', 'image',
        'lineargradient', 'radialgradient', 'stop', 'pattern', 'clippath', 'mask', 'marker',
        'filter', 'feblend', 'fecolormatrix', 'fecomponenttransfer', 'fecomposite', 'feconvolvematrix', 'fediffuselighting',
        'fedisplacementmap', 'fedistantlight', 'fedropshadow', 'feflood', 'fefunca', 'fefuncb', 'fefuncg', 'fefuncr',
        'fegaussianblur', 'femerge', 'femergenode', 'femorphology', 'feoffset', 'fepointlight', 'fespecularlighting',
        'fespotlight', 'fetile', 'feturbulence', 'switch', 'view',
    ];

    public const ALLOWED_ATTRIBUTES = [
        'id', 'class', 'xmlns', 'xmlns:xlink', 'version', 'viewbox', 'preserveaspectratio', 'width', 'height', 'x', 'y', 'x1', 'y1', 'x2', 'y2',
        'cx', 'cy', 'r', 'rx', 'ry', 'd', 'points', 'transform', 'fill', 'fill-opacity', 'fill-rule', 'stroke', 'stroke-width',
        'stroke-linecap', 'stroke-linejoin', 'stroke-miterlimit', 'stroke-dasharray', 'stroke-dashoffset', 'stroke-opacity',
        'opacity', 'color', 'display', 'visibility', 'overflow', 'clip-path', 'clip-rule', 'mask', 'filter', 'marker-start', 'marker-mid',
        'marker-end', 'font-family', 'font-size', 'font-weight', 'font-style', 'text-anchor', 'dominant-baseline', 'alignment-baseline',
        'letter-spacing', 'word-spacing', 'text-decoration', 'dx', 'dy', 'rotate', 'textlength', 'lengthadjust',
        'gradientunits', 'gradienttransform', 'spreadmethod', 'offset', 'stop-color', 'stop-opacity', 'fx', 'fy', 'fr',
        'patternunits', 'patterncontentunits', 'patterntransform', 'clippathunits', 'maskunits', 'maskcontentunits',
        'markerwidth', 'markerheight', 'markerunits', 'refx', 'refy', 'orient', 'href', 'xlink:href',
        'in', 'in2', 'result', 'stddeviation', 'mode', 'type', 'values', 'operator', 'k1', 'k2', 'k3', 'k4', 'scale',
        'xchannelselector', 'ychannelselector', 'flood-color', 'flood-opacity', 'lighting-color', 'surfacescale', 'diffuseconstant',
        'specularconstant', 'specularexponent', 'azimuth', 'elevation', 'z', 'pointsatx', 'pointsaty', 'pointsatz', 'limitingconeangle',
        'basefrequency', 'numoctaves', 'seed', 'stitchtiles', 'radius', 'order', 'kernelmatrix', 'divisor', 'bias', 'targetx', 'targety',
        'edgemode', 'kernelunitlength', 'preservealpha', 'tablevalues', 'slope', 'intercept', 'amplitude', 'exponent',
        'filterunits', 'primitiveunits', 'color-interpolation-filters', 'vector-effect', 'shape-rendering', 'text-rendering',
        'image-rendering', 'paint-order', 'mix-blend-mode', 'isolation', 'role', 'aria-label', 'aria-hidden', 'aria-labelledby', 'focusable',
        'startoffset', 'method', 'spacing', 'pathlength',
    ];

    /**
     * @return string|null sanitised SVG markup, or null if the input cannot be accepted
     */
    public function sanitize(string $svg): ?string
    {
        if ($svg === '' || strlen($svg) > self::MAX_BYTES) {
            return null;
        }

        // Compressed SVG (svgz) or binary data is never accepted.
        if (str_starts_with($svg, "\x1f\x8b") || str_contains($svg, "\0")) {
            return null;
        }

        // Drop the DOCTYPE (and with it every internal entity declaration) before parsing.
        $svg = preg_replace('/<!DOCTYPE[^>\[]*(\[[^\]]*\])?[^>]*>/is', '', $svg) ?? '';

        if (stripos($svg, '<!ENTITY') !== false || stripos($svg, '<!DOCTYPE') !== false) {
            return null;
        }

        $document = new DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        $loaded = $document->loadXML($svg, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $root = $loaded ? $document->documentElement : null;

        if (! $root instanceof DOMElement || strtolower($root->localName) !== 'svg') {
            return null;
        }

        // Remove everything outside the root element (comments, processing instructions such as <?xml-stylesheet?>).
        foreach (iterator_to_array($document->childNodes) as $node) {
            if ($node !== $root) {
                $document->removeChild($node);
            }
        }

        $this->cleanElement($root);

        if (! $root->hasAttribute('xmlns')) {
            $root->setAttribute('xmlns', 'http://www.w3.org/2000/svg');
        }

        $output = $document->saveXML($root);

        return $output === false ? null : $output;
    }

    /**
     * Intrinsic size read from width/height or the viewBox.
     *
     * @return array{0: ?int, 1: ?int}
     */
    public function dimensions(string $svg): array
    {
        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $loaded = $document->loadXML($svg, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $root = $loaded ? $document->documentElement : null;

        if (! $root instanceof DOMElement) {
            return [null, null];
        }

        $width = $this->length($root->getAttribute('width'));
        $height = $this->length($root->getAttribute('height'));

        if ((! $width || ! $height) && preg_match('/^\s*[\d.\-]+[\s,]+[\d.\-]+[\s,]+([\d.]+)[\s,]+([\d.]+)\s*$/', $root->getAttribute('viewBox'), $match)) {
            $width = $width ?: (int) round((float) $match[1]);
            $height = $height ?: (int) round((float) $match[2]);
        }

        return [$width ?: null, $height ?: null];
    }

    protected function length(string $value): ?int
    {
        return preg_match('/^\s*([\d.]+)\s*(px)?\s*$/i', $value, $match) ? max(1, (int) round((float) $match[1])) : null;
    }

    protected function cleanElement(DOMElement $element): void
    {
        foreach (iterator_to_array($element->attributes) as $attribute) {
            $name = strtolower($attribute->nodeName);
            $value = (string) $attribute->nodeValue;

            if (! in_array($name, self::ALLOWED_ATTRIBUTES, true) || str_starts_with($name, 'on')) {
                $element->removeAttributeNode($attribute);

                continue;
            }

            if ($name === 'href' || $name === 'xlink:href') {
                if (! $this->isSafeReference($value, strtolower($element->localName) === 'image')) {
                    $element->removeAttributeNode($attribute);
                }

                continue;
            }

            if ($this->hasDangerousValue($value)) {
                $element->removeAttributeNode($attribute);
            }
        }

        foreach (iterator_to_array($element->childNodes) as $child) {
            $this->cleanNode($child);
        }
    }

    protected function cleanNode(DOMNode $node): void
    {
        if ($node->nodeType === XML_TEXT_NODE) {
            return;
        }

        if (! $node instanceof DOMElement) {
            // Comments, CDATA sections, processing instructions, entity references.
            $node->parentNode?->removeChild($node);

            return;
        }

        if (! in_array(strtolower($node->localName), self::ALLOWED_ELEMENTS, true)
            || ($node->namespaceURI !== null && $node->namespaceURI !== 'http://www.w3.org/2000/svg')) {
            $node->parentNode?->removeChild($node);

            return;
        }

        $this->cleanElement($node);
    }

    /**
     * Only same-document references (#id) are allowed; <image> may additionally embed a raster data URI.
     */
    protected function isSafeReference(string $value, bool $isImage): bool
    {
        $value = trim($value);

        if (preg_match('/^#[A-Za-z_][\w\-:.]*$/', $value)) {
            return true;
        }

        return $isImage && preg_match('#^data:image/(png|jpe?g|gif|webp);base64,[A-Za-z0-9+/=\s]+$#', $value) === 1;
    }

    /**
     * Presentation attributes may reference paint servers with url(#id) – anything else that looks like a URL or script is refused.
     */
    protected function hasDangerousValue(string $value): bool
    {
        $probe = strtolower(preg_replace('/[\x00-\x20\x7F]+/', '', html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?? '');

        if (preg_match('/(javascript|vbscript|data|file|https?|ftp):/', $probe) || str_contains($probe, 'expression(') || str_contains($probe, '@import') || str_contains($probe, '//')) {
            return true;
        }

        if (str_contains($probe, 'url(')) {
            preg_match_all('/url\(([^)]*)\)/', $probe, $matches);

            foreach ($matches[1] as $target) {
                if (! preg_match('/^["\']?#[a-z_][\w\-:.]*["\']?$/', $target)) {
                    return true;
                }
            }
        }

        return false;
    }
}
