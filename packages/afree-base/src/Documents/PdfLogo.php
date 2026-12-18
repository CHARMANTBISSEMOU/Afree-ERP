<?php

declare(strict_types=1);

namespace Afree\Base\Documents;

/** Safely embeds only validated raster logos; no external resource is ever requested by the PDF. */
final class PdfLogo
{
    /** @return array{width:int,height:int,filter:string,color:string,bytes:string}|null */
    public function encode(?string $bytes, ?string $mime): ?array
    {
        if ($bytes === null || strlen($bytes) > 2 * 1024 * 1024
            || ! in_array($mime, ['image/png', 'image/jpeg'], true)) {
            return null;
        }

        $info = @getimagesizefromstring($bytes);
        if ($info === false || $info['mime'] !== $mime
            || $info[0] < 1 || $info[1] < 1 || $info[0] > 4096 || $info[1] > 4096) {
            return null;
        }
        [$width, $height] = $info;

        if ($mime === 'image/jpeg') {
            $channels = $info['channels'] ?? 0;
            if (($info['bits'] ?? 0) !== 8 || ! in_array($channels, [1, 3, 4], true)
                || ! str_contains($bytes, "\xFF\xD9")) {
                return null;
            }

            // A PDF tint transform converts JPEG colors to gray without relying on the PHP GD extension.
            $color = match ($channels) {
                1 => '/DeviceGray',
                3 => 'rgb',
                4 => 'cmyk',
            };

            return compact('width', 'height', 'color', 'bytes') + ['filter' => '/DCTDecode'];
        }

        $gray = $this->pngToGray($bytes, $width, $height);
        if ($gray === null) {
            return null;
        }

        return $gray + ['filter' => '/FlateDecode', 'color' => '/DeviceGray'];
    }

    /** @return array{width:int,height:int,bytes:string}|null */
    private function pngToGray(string $png, int $width, int $height): ?array
    {
        if (strlen($png) < 33) {
            return null;
        }
        $header = unpack('Cdepth/Ctype/Ccompression/Cfilter/Cinterlace', $png, 24);
        $channels = [0 => 1, 2 => 3, 3 => 1, 4 => 2, 6 => 4][$header['type']] ?? 0;
        $depth = $header['depth'];
        $type = $header['type'];
        if ($channels < 1 || ! in_array($depth, [1, 2, 4, 8, 16], true)
            || ($depth < 8 && $type !== 0 && $type !== 3) || ($depth === 16 && $type === 3)
            || $header['compression'] !== 0 || $header['filter'] !== 0 || $header['interlace'] > 1) {
            return null;
        }

        $compressed = $palette = $transparency = '';
        for ($position = 8, $size = strlen($png); $position + 12 <= $size; $position += 12 + $length) {
            $length = unpack('N', $png, $position)[1];
            if ($length > $size - $position - 12) {
                return null;
            }
            $kind = substr($png, $position + 4, 4);
            $data = substr($png, $position + 8, $length);
            match ($kind) {
                'PLTE' => $palette = $data,
                'tRNS' => $transparency = $data,
                'IDAT' => $compressed .= $data,
                default => null,
            };
            if ($kind === 'IEND') {
                break;
            }
        }

        $passes = $header['interlace'] === 0 ? [[0, 0, 1, 1]] : [
            [0, 0, 8, 8], [4, 0, 8, 8], [0, 4, 4, 8], [2, 0, 4, 4],
            [0, 2, 2, 4], [1, 0, 2, 2], [0, 1, 1, 2],
        ];
        $padded = static fn (int $length, int $step): int => intdiv($length + $step - 1, $step);
        $bits = $channels * $depth;
        // Feed zlib in small chunks and keep only the current scanlines. A valid
        // 4096×4096 RGBA PNG may unpack to well over PHP's default memory limit.
        $inflator = inflate_init(ZLIB_ENCODING_DEFLATE);
        if ($inflator === false) {
            return null;
        }
        $inputOffset = 0;
        $inputSize = strlen($compressed);
        $outputOffset = 0;
        $inflated = '';
        $read = static function (int $size) use ($inflator, $compressed, &$inputOffset, $inputSize, &$outputOffset, &$inflated): ?string {
            while (strlen($inflated) - $outputOffset < $size && $inputOffset < $inputSize) {
                $chunk = substr($compressed, $inputOffset, 2048);
                $inputOffset += strlen($chunk);
                $out = @inflate_add($inflator, $chunk, $inputOffset === $inputSize ? ZLIB_FINISH : ZLIB_NO_FLUSH);
                if ($out === false) {
                    return null;
                }
                $inflated = substr($inflated, $outputOffset).$out;
                $outputOffset = 0;
            }
            if (strlen($inflated) - $outputOffset < $size) {
                return null;
            }
            $part = substr($inflated, $outputOffset, $size);
            $outputOffset += $size;

            return $part;
        };

        // Keep at least ~300 dpi for the width used in the document, capping embedded data and memory.
        $stride = max(1, $padded(max($width, $height), 512));
        $outWidth = $padded($width, $stride);
        $outHeight = $padded($height, $stride);
        $output = str_repeat("\xFF", $outWidth * $outHeight);

        $paletteGrays = '';
        for ($index = 0, $count = intdiv(strlen($palette), 3); $index < $count; $index++) {
            $offset = $index * 3;
            $gray = $this->luminance(ord($palette[$offset]), ord($palette[$offset + 1]), ord($palette[$offset + 2]));
            $alpha = isset($transparency[$index]) ? ord($transparency[$index]) : 255;
            $paletteGrays .= chr($this->blend($gray, $alpha));
        }
        $transparent = (($type === 0 && strlen($transparency) === 2) || ($type === 2 && strlen($transparency) === 6))
            ? unpack('n*', $transparency) : null;
        $max = (1 << $depth) - 1;
        $sample = static function (string $row, int $i) use ($depth, $max): int {
            if ($depth === 8) {
                return ord($row[$i]);
            }
            if ($depth === 16) {
                return (ord($row[$i * 2]) << 8) | ord($row[$i * 2 + 1]);
            }

            return (ord($row[intdiv($i * $depth, 8)]) >> (8 - $depth - (($i * $depth) % 8))) & $max;
        };
        $scale = static fn (int $v): int => intdiv($v * 255 + intdiv($max, 2), $max);

        $transparentRgb = array_values($transparent ?? []);
        $bpp = $padded($bits, 8);
        foreach ($passes as [$sx, $sy, $dx, $dy]) {
            if ($sx >= $width || $sy >= $height) {
                continue;
            }
            $length = $padded($padded($width - $sx, $dx) * $bits, 8);
            $previous = str_repeat("\0", $length);
            for ($y = $sy; $y < $height; $y += $dy) {
                $scanline = $read($length + 1);
                if ($scanline === null || ($filter = ord($scanline[0])) > 4) {
                    return null;
                }
                $row = substr($scanline, 1);

                if ($filter !== 0) {
                    $this->unfilter($row, $previous, $length, $bpp, $filter);
                }
                $previous = $row;
                if ($y % $stride !== 0) {
                    continue;
                }

                for ($x = $sx, $i = 0; $x < $width; $x += $dx, $i += $channels) {
                    if ($x % $stride !== 0) {
                        continue;
                    }
                    $outOffset = intdiv($y, $stride) * $outWidth + intdiv($x, $stride);
                    $r = $sample($row, $i);
                    if ($type === 3) {
                        $output[$outOffset] = $paletteGrays[$r] ?? "\xFF";
                        continue;
                    }
                    $g = $channels >= 3 ? $sample($row, $i + 1) : $r;
                    $b = $channels >= 3 ? $sample($row, $i + 2) : $r;
                    $alpha = match ($type) {
                        4 => $scale($sample($row, $i + 1)),
                        6 => $scale($sample($row, $i + 3)),
                        0 => $r === ($transparent[1] ?? null) ? 0 : 255,
                        2 => [$r, $g, $b] === $transparentRgb ? 0 : 255,
                    };
                    $output[$outOffset] = chr($this->blend($this->luminance($scale($r), $scale($g), $scale($b)), $alpha));
                }
            }
        }

        if ($read(1) !== null || inflate_get_status($inflator) !== ZLIB_STREAM_END
            || inflate_get_read_len($inflator) !== $inputSize) {
            return null;
        }
        $grayBytes = gzcompress($output);

        return $grayBytes === false ? null : ['width' => $outWidth, 'height' => $outHeight, 'bytes' => $grayBytes];
    }

    private function unfilter(string &$row, string $previous, int $length, int $bpp, int $filter): void
    {
        for ($i = 0; $i < $length; $i++) {
            $left = $i < $bpp ? 0 : ord($row[$i - $bpp]);
            $up = ord($previous[$i]);
            $value = match ($filter) {
                1 => $left,
                2 => $up,
                3 => intdiv($left + $up, 2),
                4 => $this->paeth($left, $up, $i < $bpp ? 0 : ord($previous[$i - $bpp])),
            };
            $row[$i] = chr((ord($row[$i]) + $value) & 255);
        }
    }

    private function paeth(int $a, int $b, int $c): int
    {
        $p = $a + $b - $c;
        $pa = abs($p - $a);
        $pb = abs($p - $b);

        return $pa <= $pb && $pa <= abs($p - $c) ? $a : ($pb <= abs($p - $c) ? $b : $c);
    }

    private function luminance(int $r, int $g, int $b): int
    {
        return intdiv($r * 299 + $g * 587 + $b * 114 + 500, 1000);
    }

    private function blend(int $gray, int $alpha): int
    {
        return intdiv($gray * $alpha + 255 * (255 - $alpha) + 127, 255);
    }
}
