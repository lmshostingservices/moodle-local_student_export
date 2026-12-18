<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace local_student_export\local;

/**
 * Makes HTML safe to hand to TCPDF.
 *
 * TCPDF downloads every image, stylesheet and similar resource that HTML points at. Student and
 * teacher text must never make the Moodle server request an address, so images from known file
 * areas are read through the File API and inlined, and every other external source is removed
 * before the PDF is written.
 *
 * @package    local_student_export
 * @copyright  2026 LMS Labs (LMS Hosting Services)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class pdf_html {
    /** @var string[] Image types TCPDF may embed from inline data. */
    private const IMAGE_MIMETYPES = ['image/png', 'image/jpeg', 'image/gif'];

    /** @var int Largest image, in bytes, that is embedded in an export. */
    private const MAX_IMAGE_BYTES = 10485760;

    /**
     * Prepare user-authored HTML from one file area for the PDF.
     *
     * Rewrites @@PLUGINFILE@@ links, formats the text, then replaces images that belong to
     * that file area with their stored content.
     *
     * @param string $text Raw text as stored in the database.
     * @param int $format Text format.
     * @param \context $context Context the text and files belong to.
     * @param string $component File area component.
     * @param string $filearea File area name.
     * @param int $itemid File area item id.
     * @return string
     */
    public static function format_area_text(
        string $text,
        int $format,
        \context $context,
        string $component,
        string $filearea,
        int $itemid
    ): string {
        global $CFG;
        require_once($CFG->libdir . '/filelib.php');

        $text = file_rewrite_pluginfile_urls($text, 'pluginfile.php', $context->id, $component, $filearea, $itemid);
        $html = format_text($text, $format, ['context' => $context]);

        return self::embed_area_images($html, $context->id, $component, $filearea, $itemid);
    }

    /**
     * Replace images that point at one file area with inline image data read through the File API.
     *
     * Images that point anywhere else are left for {@see self::remove_external_sources()}.
     *
     * @param string $html Formatted HTML.
     * @param int $contextid Expected context id.
     * @param string $component Expected component.
     * @param string $filearea Expected file area.
     * @param int $itemid Expected item id.
     * @return string
     */
    public static function embed_area_images(
        string $html,
        int $contextid,
        string $component,
        string $filearea,
        int $itemid
    ): string {
        return preg_replace_callback('/<img\b[^>]*>/i', function (array $matches) use ($contextid, $component, $filearea, $itemid) {
            $tag = $matches[0];
            $src = self::get_attribute($tag, 'src');
            if ($src === null) {
                return $tag;
            }

            $file = self::find_area_file($src, $contextid, $component, $filearea, $itemid);
            if (!$file) {
                return $tag;
            }

            $datauri = 'data:' . $file->get_mimetype() . ';base64,' . base64_encode($file->get_content());
            return self::set_attribute($tag, 'src', $datauri);
        }, $html) ?? '';
    }

    /**
     * Remove everything that would make TCPDF read a file or request an address.
     *
     * Only inline PNG, JPEG and GIF images survive. Other images are replaced with their
     * alternative text. Stylesheet links, TCPDF method calls, embedded objects and CSS url()
     * references are removed.
     *
     * @param string $html HTML about to be written to the PDF.
     * @return string
     */
    public static function remove_external_sources(string $html): string {
        // Elements TCPDF may load content for, or that have no place in a PDF.
        $blocked = 'script|iframe|object|embed|video|audio|svg|math|frameset|applet';
        $html = preg_replace('#<(' . $blocked . ')\b.*?</\1\s*>#is', '', $html) ?? '';
        $html = preg_replace(
            '#<\s*/?\s*(link|tcpdf|source|track|frame|base|meta|param|' . $blocked . ')\b[^>]*>#is',
            '',
            $html
        ) ?? '';

        // Style blocks: drop CSS references.
        $html = preg_replace_callback('#(<style\b[^>]*>)(.*?)(</style\s*>)#is', function (array $matches) {
            return $matches[1] . self::clean_css($matches[2]) . $matches[3];
        }, $html) ?? '';

        // Every remaining tag: images keep inline image data only, other tags lose attributes
        // that can point at external resources.
        $html = preg_replace_callback('#<[a-zA-Z][^>]*>#', function (array $matches) {
            $tag = $matches[0];

            if (preg_match('#^<img\b#i', $tag)) {
                $src = self::get_attribute($tag, 'src');
                if ($src !== null && self::is_safe_inline_image($src)) {
                    return '<img src="' . $src . '"' . self::copy_size_attributes($tag) . ' />';
                }

                $alt = trim((string)self::get_attribute($tag, 'alt'));
                $label = $alt !== '' ? $alt : get_string('pdfimageremoved', 'local_student_export');
                return '<em>[' . s($label) . ']</em>';
            }

            $tag = preg_replace(
                '/\s(background|src|srcset|lowsrc|dynsrc|poster|xlink:href|data)\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i',
                '',
                $tag
            ) ?? '';

            return preg_replace_callback('/(\sstyle\s*=\s*)("[^"]*"|\'[^\']*\')/i', function (array $style) {
                return $style[1] . self::clean_css($style[2]);
            }, $tag) ?? '';
        }, $html) ?? '';

        return $html;
    }

    /**
     * Write HTML to a PDF after removing every external source.
     *
     * @param \pdf $pdf PDF document.
     * @param string $html HTML to write.
     */
    public static function write(\pdf $pdf, string $html): void {
        $pdf->writeHTML(self::remove_external_sources($html), true, false, true, false, '');
    }

    /**
     * Remove url() references and imports from CSS.
     *
     * @param string $css CSS text.
     * @return string
     */
    private static function clean_css(string $css): string {
        $css = preg_replace('/url\s*\([^)]*\)/i', 'none', $css) ?? '';
        $css = preg_replace('/@import\b[^;]*;?/i', '', $css) ?? '';
        return preg_replace('/expression\s*\(/i', '(', $css) ?? '';
    }

    /**
     * Whether an image source is inline PNG, JPEG or GIF data.
     *
     * @param string $src Image source.
     * @return bool
     */
    private static function is_safe_inline_image(string $src): bool {
        return (bool)preg_match('#^data:image/(png|jpeg|jpg|gif);base64,[A-Za-z0-9+/=\s]+$#i', $src);
    }

    /**
     * Copy plain numeric width and height from an image tag.
     *
     * @param string $tag Original tag.
     * @return string
     */
    private static function copy_size_attributes(string $tag): string {
        $attributes = '';
        foreach (['width', 'height'] as $name) {
            $value = self::get_attribute($tag, $name);
            if ($value !== null && preg_match('/^\d{1,4}(px|%)?$/', trim($value))) {
                $attributes .= ' ' . $name . '="' . trim($value) . '"';
            }
        }

        $style = self::get_attribute($tag, 'style');
        $sizepattern = '/(?:^|;)\s*(width|height)\s*:\s*(\d{1,4}(?:px|%|mm)?)\s*(?=;|$)/i';
        if ($style !== null && preg_match_all($sizepattern, $style, $m, PREG_SET_ORDER)) {
            $parts = [];
            foreach ($m as $match) {
                $parts[] = strtolower($match[1]) . ':' . $match[2];
            }
            $attributes .= ' style="' . implode(';', $parts) . '"';
        }

        return $attributes;
    }

    /**
     * Find the stored file an image source points at, when it belongs to the expected area.
     *
     * @param string $src Image source, HTML-encoded.
     * @param int $contextid Expected context id.
     * @param string $component Expected component.
     * @param string $filearea Expected file area.
     * @param int $itemid Expected item id.
     * @return \stored_file|null
     */
    private static function find_area_file(
        string $src,
        int $contextid,
        string $component,
        string $filearea,
        int $itemid
    ): ?\stored_file {
        global $CFG;

        $url = html_entity_decode($src, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $base = $CFG->wwwroot . '/pluginfile.php';

        if (strpos($url, $base) !== 0) {
            return null;
        }

        $rest = substr($url, strlen($base));
        $query = '';
        if (($pos = strpos($rest, '?')) !== false) {
            $query = substr($rest, $pos + 1);
            $rest = substr($rest, 0, $pos);
        }

        if ($rest === '' && $query !== '') {
            // Slash arguments are off: the path is in the file parameter.
            parse_str($query, $params);
            $rest = isset($params['file']) ? (string)$params['file'] : '';
        }

        $parts = array_map('rawurldecode', explode('/', ltrim($rest, '/')));
        if (count($parts) < 5) {
            return null;
        }

        [$urlcontextid, $urlcomponent, $urlfilearea, $urlitemid] = array_slice($parts, 0, 4);
        if (
            (string)$urlcontextid !== (string)$contextid ||
            $urlcomponent !== $component ||
            $urlfilearea !== $filearea ||
            (string)$urlitemid !== (string)$itemid
        ) {
            return null;
        }

        $pathparts = array_slice($parts, 4);
        $filename = array_pop($pathparts);
        foreach ($pathparts as $part) {
            if ($part === '' || $part === '.' || $part === '..') {
                return null;
            }
        }
        if ($filename === null || $filename === '' || $filename === '.' || $filename === '..') {
            return null;
        }
        $filepath = '/' . (empty($pathparts) ? '' : implode('/', $pathparts) . '/');

        $file = get_file_storage()->get_file($contextid, $component, $filearea, $itemid, $filepath, $filename);
        if (!$file || $file->is_directory()) {
            return null;
        }

        if (!in_array($file->get_mimetype(), self::IMAGE_MIMETYPES, true) || $file->get_filesize() > self::MAX_IMAGE_BYTES) {
            return null;
        }

        return $file;
    }

    /**
     * Read an attribute from a single HTML tag.
     *
     * @param string $tag HTML tag.
     * @param string $name Attribute name.
     * @return string|null
     */
    private static function get_attribute(string $tag, string $name): ?string {
        $pattern = '/\s' . preg_quote($name, '/') . '\s*=\s*("([^"]*)"|\'([^\']*)\'|([^\s>]+))/i';
        if (!preg_match($pattern, $tag, $matches)) {
            return null;
        }

        foreach ([2, 3, 4] as $index) {
            if (isset($matches[$index]) && $matches[$index] !== '') {
                return $matches[$index];
            }
        }

        return '';
    }

    /**
     * Set an attribute on a single HTML tag.
     *
     * @param string $tag HTML tag.
     * @param string $name Attribute name.
     * @param string $value New value, already safe for an attribute.
     * @return string
     */
    private static function set_attribute(string $tag, string $name, string $value): string {
        $pattern = '/\s' . preg_quote($name, '/') . '\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i';
        return preg_replace($pattern, ' ' . $name . '="' . $value . '"', $tag, 1) ?? $tag;
    }
}
