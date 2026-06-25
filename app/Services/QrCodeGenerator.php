<?php

namespace App\Services;

use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Output\QROutputInterface;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;

/**
 * Generates a QR code that encodes a given URL (typically a public form
 * link) and returns it as a self-contained SVG string.
 *
 * The QR is rendered as inline SVG so it can be embedded in HTML without
 * a second HTTP request, downloaded as an .svg file, or rasterised
 * client-side. The root <svg> element is forced to 300x300 so the image
 * has a stable visual size in the admin modal and in downloads — the
 * underlying QR matrix scales to fill that box via the viewBox.
 *
 * A high error-correction level (H = 30%) is used so the QR stays
 * scannable after the lossy recompression some browsers apply to SVG
 * downloads, and so it tolerates a logo overlay in future versions.
 */
class QrCodeGenerator
{
    /**
     * Visual side length, in CSS pixels, of the rendered QR code.
     */
    public const SIZE = 300;

    /**
     * Generate a QR code for the given URL and return it as an SVG
     * string. The returned markup is a complete, well-formed XML
     * document with a fixed 300x300 size and is safe to embed inline
     * in a Blade view (use `{!! !!}` to keep the markup literal).
     */
    public function generate(string $url): string
    {
        $options = new QROptions([
            'outputType' => QROutputInterface::MARKUP_SVG,
            'outputBase64' => false,
            'eccLevel' => EccLevel::H,
            'addQuietzone' => true,
            'svgAddXmlHeader' => true,
        ]);

        $qrcode = new QRCode($options);
        $svg = $qrcode->render($url);

        // chillerlan's SVG output sets a viewBox but no width/height on
        // the root <svg>, so browsers render the image at its natural
        // QR module size (~21-25px). Force a 300x300 visual size with
        // explicit width/height attributes; the viewBox handles the
        // internal scaling so the modules stay crisp at any zoom.
        return (string) preg_replace(
            '/<svg\b/',
            sprintf('<svg width="%d" height="%d"', self::SIZE, self::SIZE),
            $svg,
            1
        );
    }

    /**
     * Generate the QR code as a `data:image/svg+xml;base64,…` URI
     * suitable for an `<a href="…">` download link or an `<img src="…">`
     * embed. Returned string is fully self-contained — no side files.
     */
    public function dataUri(string $url): string
    {
        $svg = $this->generate($url);

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }
}
