<?php

/*
 * Gokatale platform brand (both apps): the square icon used for favicons, the app icon and the
 * small logo marks. Super admin, Website uploads one picture; brand_make_icons() cuts it into
 * every size under storage/app/public/site/brand and the setting site_icon_v (a timestamp)
 * switches every page to it. With no upload, the built-in Gokatale icons are used.
 */

if (!function_exists('gk_brand_icons')) {
    /** URLs of the current icons. $base ends with a slash (url('/').'/' or base_url()). */
    function gk_brand_icons(string $base, $version): array
    {
        $v = (string) $version;
        if ($v !== '' && $v !== '0') {
            $d = $base . 'storage/site/brand/';
            return ['512' => $d . "icon-512.png?v=$v", '192' => $d . "icon-192.png?v=$v", '180' => $d . "icon-180.png?v=$v",
                '32' => $d . "icon-32.png?v=$v", 'ico' => $d . "favicon.ico?v=$v", 'custom' => true];
        }
        $d = $base . 'assets/gokatale/';
        return ['512' => $d . 'icon-512.png', '192' => $d . 'icon-192.png', '180' => $d . 'icon-180.png',
            '32' => $d . 'icon-192.png', 'ico' => $base . 'favicon.ico', 'custom' => false];
    }

    /** The small square logo mark as an <img>. */
    function gk_brand_mark(array $icons, int $size = 34, string $class = 'gk-brand-mark', string $alt = ''): string
    {
        return '<img class="' . $class . '" src="' . htmlspecialchars($icons['192'], ENT_QUOTES) . '" width="' . $size . '" height="' . $size
            . '" alt="' . htmlspecialchars($alt, ENT_QUOTES) . '" style="width:' . $size . 'px;height:' . $size . 'px;border-radius:' . round($size * .24) . 'px;object-fit:cover;flex:none">';
    }

    /** The full logo picture when one is uploaded ($logoUrl), else the mark and the name. */
    function gk_brand_logo(array $icons, ?string $logoUrl, string $name, int $height = 40, string $after = ""): string
    {
        $e = fn ($s) => htmlspecialchars((string) $s, ENT_QUOTES, "UTF-8");
        if ($logoUrl) {
            return "<img class=\"gk-logo-img\" src=\"" . $e($logoUrl) . "\" alt=\"" . $e($name) . "\" style=\"height:{$height}px;width:auto;max-width:260px;object-fit:contain;display:block\">" . ($after !== "" ? " <span>" . $e($after) . "</span>" : "");
        }
        return gk_brand_mark($icons, (int) round($height * .85)) . " <span>" . $e($after !== "" ? $after : $name) . "</span>";
    }

    /** Cuts an uploaded picture (centre square) into icon-512/192/180/32.png and favicon.ico in $dir. */
    function gk_brand_make_icons(string $src, string $dir): void
    {
        $data = file_get_contents($src);
        $img = $data !== false ? @imagecreatefromstring($data) : false;
        if (!$img) {
            throw new RuntimeException('That picture could not be read. Use a PNG, JPG or WebP.');
        }
        $w = imagesx($img); $h = imagesy($img); $s = min($w, $h);
        $x = (int) (($w - $s) / 2); $y = (int) (($h - $s) / 2);
        if (!is_dir($dir)) mkdir($dir, 0775, true);
        foreach ([512, 192, 180, 32] as $n) {
            $out = imagecreatetruecolor($n, $n);
            imagealphablending($out, false); imagesavealpha($out, true);
            imagefill($out, 0, 0, imagecolorallocatealpha($out, 0, 0, 0, 127));
            imagecopyresampled($out, $img, 0, 0, $x, $y, $n, $n, $s, $s);
            imagepng($out, "$dir/icon-$n.png");
            imagedestroy($out);
        }
        imagedestroy($img);
        $png = file_get_contents("$dir/icon-32.png");
        file_put_contents("$dir/favicon.ico", pack('vvv', 0, 1, 1) . pack('CCCCvvVV', 32, 32, 0, 0, 1, 32, strlen($png), 22) . $png);
    }
}
