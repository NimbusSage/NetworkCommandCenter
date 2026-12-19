<?php
/**
 * Server-side QR code rendering.
 *
 * The QR is generated in PHP and emitted as inline SVG, so the encoded text
 * (which can contain a TOTP secret) never has to reach JavaScript or a
 * third-party script. Pure PHP via bacon/bacon-qr-code; no GD or Imagick.
 */

use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Encoder\Encoder;

/**
 * Render $text as a crisp black-on-white SVG QR code.
 *
 * @param int $scale  Pixels per module.
 * @param int $margin Quiet zone in modules (the QR spec recommends 4).
 * @throws InvalidArgumentException on empty input.
 */
function qr_svg(string $text, int $scale = 4, int $margin = 4): string
{
    if ($text === '') {
        throw new InvalidArgumentException('Cannot render an empty QR code.');
    }
    $scale = max(1, $scale);
    $margin = max(0, $margin);

    $matrix = Encoder::encode($text, ErrorCorrectionLevel::M())->getMatrix();
    $size = $matrix->getWidth();
    $view = $size + 2 * $margin;

    // Coalesce horizontal runs of dark modules into single rects.
    $rects = [];
    for ($y = 0; $y < $size; $y++) {
        $x = 0;
        while ($x < $size) {
            if ($matrix->get($x, $y) !== 1) {
                $x++;
                continue;
            }
            $start = $x;
            while ($x < $size && $matrix->get($x, $y) === 1) {
                $x++;
            }
            $rects[] = '<rect x="' . ($start + $margin) . '" y="' . ($y + $margin)
                . '" width="' . ($x - $start) . '" height="1"/>';
        }
    }

    return '<svg xmlns="http://www.w3.org/2000/svg" width="' . ($view * $scale)
        . '" height="' . ($view * $scale) . '" viewBox="0 0 ' . $view . ' ' . $view
        . '" role="img" aria-label="QR code" shape-rendering="crispEdges">'
        . '<rect width="100%" height="100%" fill="#ffffff"/>'
        . '<g fill="#000000">' . implode('', $rects) . '</g>'
        . '</svg>';
}

/** QR for a TOTP otpauth:// URI, sized for the setup screens. */
function totp_qr_svg(string $otpauthUri): string
{
    return qr_svg($otpauthUri, 4, 4);
}
