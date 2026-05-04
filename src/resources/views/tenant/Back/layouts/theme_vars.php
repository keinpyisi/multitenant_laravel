<?php

use App\Enums\TenantContextKey;
use App\Http\Facades\TenantContext;

// ---------- helpers ----------
$dotHueShade = static function (?string $bg, string $defHue, int $defShade): array {
    if (is_string($bg) && preg_match('/^bg-([a-z0-9-]+)-(\d{2,3})$/i', $bg, $m)) {
        return [$m[1], (int) $m[2]];
    }
    if (is_string($bg) && preg_match('/^bg-(white|black|transparent|current|inherit)$/i', $bg, $m)) {
        return [$m[1], $defShade];
    }

    return [$defHue, $defShade];
};
$mk = static fn (string $prefix, string $hue, int $shade) => "{$prefix}-{$hue}-{$shade}";

// ---------- read direct keys ----------
$primaryBg =
  TenantContext::get(TenantContextKey::BRAND_PRIMARY->value) ??
  (TenantContext::get(TenantContextKey::BUTTON_COLOR->value) ?? 'bg-emerald-600');

$accentBg = TenantContext::get(TenantContextKey::BRAND_ACCENT->value) ?? 'bg-indigo-500';
$successBg = TenantContext::get(TenantContextKey::STATUS_SUCCESS->value) ?? 'bg-emerald-600';
$warningBg = TenantContext::get(TenantContextKey::STATUS_WARNING->value) ?? 'bg-amber-500';
$dangerBg = TenantContext::get(TenantContextKey::STATUS_DANGER->value) ?? 'bg-rose-600';
$infoBg = TenantContext::get(TenantContextKey::STATUS_INFO->value) ?? 'bg-sky-600';

$neutralHue = TenantContext::get(TenantContextKey::UI_NEUTRAL_HUE->value) ?? 'gray';
$surfaceBase = TenantContext::get(TenantContextKey::UI_SURFACE_BASE->value) ?? 'bg-white';
$radiusKey = TenantContext::get(TenantContextKey::UI_RADIUS->value) ?? 'md';

// Helper to detect dark mode based on surface base
$isDark = false;
if (str_contains($surfaceBase, 'black') || preg_match('/-(700|800|900|950)$/', $surfaceBase)) {
    $isDark = true;
}

// adaptive neutral & surface base
if ($isDark) {
    $neutral = [
        'textStrong' => "text-{$neutralHue}-100",      // Lighter: was 200
        'textSubtle' => "text-{$neutralHue}-300",      // Lighter: was 400
        'textMuted' => "text-{$neutralHue}-400",       // Same as before
        'textFaint' => "text-{$neutralHue}-500",       // Lighter: was 600
        'border' => "border-{$neutralHue}-700",
        'borderStrong' => "border-{$neutralHue}-600",
        'ring' => "ring-{$neutralHue}-700",
        'bgMuted' => "bg-{$neutralHue}-900",
        'bgSoft' => "bg-{$neutralHue}-800",
    ];
    $surfacePanel = "bg-{$neutralHue}-800/90";
    $surfaceCard = "bg-{$neutralHue}-800";
    $surfaceModal = "bg-{$neutralHue}-900";
    $modalHeaderBg = "bg-{$neutralHue}-800/50";
} else {
    $neutral = [
        'textStrong' => "text-{$neutralHue}-900",
        'textSubtle' => "text-{$neutralHue}-600",
        'textMuted' => "text-{$neutralHue}-500",
        'textFaint' => "text-{$neutralHue}-400",
        'border' => "border-{$neutralHue}-200",
        'borderStrong' => "border-{$neutralHue}-300",
        'ring' => "ring-{$neutralHue}-200",
        'bgMuted' => "bg-{$neutralHue}-50",
        'bgSoft' => "bg-{$neutralHue}-100",
    ];
    $surfacePanel = 'bg-white/90';
    $surfaceCard = 'bg-white';
    $surfaceModal = 'bg-white';
    $modalHeaderBg = 'bg-gray-50/50';
}

// Enhanced build function that handles both regular colors and gradients
$build = static function (string $hue, int $shade, ?string $originalBgClass = null) use ($mk, $neutral, $surfaceCard) {
    $shades = [50, 100, 200, 300, 400, 500, 600, 700, 800, 900, 950];
    $bg = $text = $ring = $border = [];
    foreach ($shades as $s) {
        $k = (string) $s;
        $bg[$k] = $mk('bg', $hue, $s);
        $text[$k] = $mk('text', $hue, $s);
        $ring[$k] = $mk('ring', $hue, $s);
        $border[$k] = $mk('border', $hue, $s);
    }
    $hoverBg = $mk('bg', $hue, min(950, $shade + 100));
    $activeBg = $mk('bg', $hue, min(950, $shade + 200));
    $focusRing = "focus-visible:ring-{$hue}-500";

    $text100 = $text['100'] ?? "text-{$hue}-100";
    $contrast = $shade >= 500 ? 'text-white' : 'text-gray-900';

    // Check if we have a gradient class to use instead of standard bg-color
    $isGradient = $originalBgClass && (str_contains($originalBgClass, 'gradient') || str_contains($originalBgClass, 'from-') || str_contains($originalBgClass, 'to-'));

    if ($isGradient) {
        // Use the full gradient class instead of bg-{hue}-{shade}
        $btn = implode(' ', [
            $originalBgClass,
            'text-white inline-flex items-center justify-center rounded-md px-3.5 py-2 text-sm font-medium',
            'hover:brightness-95 focus:outline-none focus-visible:ring-2 focus-visible:ring-offset-2',
            $focusRing,
            'disabled:opacity-50 disabled:cursor-not-allowed',
        ]);
    } else {
        // Standard solid color button
        $btn = implode(' ', [
            $mk('bg', $hue, $shade),
            'text-white inline-flex items-center justify-center rounded-md px-3.5 py-2 text-sm font-medium',
            'hover:brightness-95 focus:outline-none focus-visible:ring-2 focus-visible:ring-offset-2',
            $focusRing,
            'disabled:opacity-50 disabled:cursor-not-allowed',
        ]);
    }

    // ADAPTIVE btnGhost (Neutral/Gray)
    $btnGhost = implode(' ', [
        'inline-flex items-center justify-center rounded-md border text-sm font-medium transition',
        $neutral['border'] ?? 'border-gray-300',
        $surfaceCard ?? 'bg-white',
        $neutral['textSubtle'] ?? 'text-gray-800',
        'hover:'.($neutral['bgSoft'] ?? 'bg-gray-50'),
        'focus:outline-none focus-visible:ring-2 focus-visible:ring-offset-2',
        "focus-visible:ring-{$hue}-300",
    ]);

    // COLORED OUTLINE — border + text only (no fill); light tint on hover
    $btnOutline = implode(' ', [
        'inline-flex items-center justify-center rounded-md border-2 text-sm font-medium transition',
        "border-{$hue}-600 text-{$hue}-700",
        'bg-transparent',
        'hover:'.($bg['50'] ?? "bg-{$hue}-50"),
        'focus:outline-none focus-visible:ring-2 focus-visible:ring-offset-2',
        "focus-visible:ring-{$hue}-300",
    ]);

    // BORDERLESS LINK/GHOST
    $btnLink = implode(' ', [
        'inline-flex items-center justify-center rounded-md text-sm font-medium transition border border-transparent',
        $neutral['textSubtle'] ?? 'text-gray-800',
        'hover:'.($neutral['bgSoft'] ?? 'bg-gray-100'),
        'focus:outline-none focus-visible:ring-2 focus-visible:ring-offset-2',
        "focus-visible:ring-{$hue}-300",
    ]);

    $chipSoft = implode(' ', [$bg['50'], $ring['100'], $text['700'], 'ring-1 rounded-full px-3 py-1 text-sm']);
    $badgeSoft = implode(' ', [
        $bg['50'],
        $text['700'],
        'ring-1',
        $ring['100'],
        'rounded-md px-2 py-0.5 text-xs font-medium',
    ]);

    $activeShade = min(950, $shade + 100);
    $pressBg = "active:bg-{$hue}-{$activeShade}";
    $pressRing = "active:ring-{$hue}-300";
    $pressText = 'active:text-white';
    $pressBorder = 'active:border-transparent';
    $pressAll = implode(' ', [$pressBg, $pressText, $pressBorder, $pressRing]);

    $segBase = 'inline-flex items-center rounded-md border px-3 py-1.5 text-xs font-medium transition-colors';
    $header = implode(' ', [$mk('bg', $hue, $shade), 'flex h-16 items-center justify-between border-b px-4']);

    $btnBg = $mk('bg', $hue, $shade);
    $btnStrk = str_replace('bg-', 'stroke-', $btnBg);
    $textVar = str_replace('bg-', 'text-', $btnBg);

    return [
        'meta' => [
            'hue' => $hue,
            'shade' => $shade,
            'bg_base' => $isGradient ? $originalBgClass : $mk('bg', $hue, $shade),
            'text_base' => $mk('text', $hue, $shade),
            'ring_base' => $mk('ring', $hue, $shade),
            'hover_bg' => $hoverBg,
            'active_bg' => $isGradient ? $originalBgClass : $activeBg,
            'focus_ring' => $focusRing,
        ],
        'bg' => $bg,
        'text' => $text,
        'ring' => $ring,
        'border' => $border,

        'bgClass' => $isGradient ? $originalBgClass : $mk('bg', $hue, $shade),
        'bg50' => $bg['50'],
        'bgSoft' => $bg['50'],
        'text600' => $text['600'],
        'text700' => $text['700'],
        'ring100' => $ring['100'],
        'border200' => $border['200'],
        'border600' => $border['600'],
        'border500' => $border['500'],
        'ring400' => $ring['400'],
        'focusRing400' => "focus-visible:{$ring['400']}",
        'textClass' => $text100,
        'textSubtle' => $text100,
        'textOnBrand' => $contrast,
        'headerClasses' => $header,

        'btn' => $btn,
        'btnGhost' => $btnGhost,
        'btnOutline' => $btnOutline,
        'btnLink' => $btnLink,
        'chipSoft' => $chipSoft,
        'badgeSoft' => $badgeSoft,
        'color' => $hue,
        'hoverText600' => 'hover:'.($text['600'] ?? "text-{$hue}-600"),
        'focusBorder500' => "focus:border-{$hue}-500",
        'focusRing200' => "focus:ring-{$hue}-200",
        'pressBg' => $pressBg,
        'pressRing' => $pressRing,
        'pressText' => $pressText,
        'pressBorder' => $pressBorder,
        'pressAll' => $pressAll,
        'segBase' => $segBase,

        'buttonBgColor' => $btnBg,
        'buttonStrokeColor' => $btnStrk,
        'textColor' => $textVar,
        'brandBg' => $mk('bg', $hue, $shade),
    ];
};

// ---------- build palettes ----------
[$pHue, $pShade] = $dotHueShade($primaryBg, 'indigo', 600);
[$aHue, $aShade] = $dotHueShade($accentBg, 'indigo', 500);
[$sHue, $sShade] = $dotHueShade($successBg, 'emerald', 600);
[$wHue, $wShade] = $dotHueShade($warningBg, 'amber', 500);
[$dHue, $dShade] = $dotHueShade($dangerBg, 'rose', 600);
[$iHue, $iShade] = $dotHueShade($infoBg, 'sky', 600);

$primary = $build($pHue, $pShade, $primaryBg);
$accent = $build($aHue, $aShade, $accentBg);
$success = $build($sHue, $sShade, $successBg);
$warning = $build($wHue, $wShade, $warningBg);
$danger = $build($dHue, $dShade, $dangerBg);
$info = $build($iHue, $iShade, $infoBg);

// Header override
$headerBgOverride = TenantContext::get(TenantContextKey::UI_HEADER_BG->value) ?? null;
if ($headerBgOverride) {
    // Check if it's a gradient class
    if (str_contains($headerBgOverride, 'bg-gradient-')) {
        // Use gradient directly without parsing
        $headerBg = $headerBgOverride;
        $headerClasses = '';
        $headerTextOnBrand = 'text-white'; // Default to white text on gradients
        $headerTextSubtle = 'text-white/70'; // Subtle white text
    } else {
        // Parse solid color normally
        [$hHue, $hShade] = $dotHueShade($headerBgOverride, $pHue, $pShade);
        $headerPal = $build($hHue, $hShade, $headerBgOverride);
        $headerBg = $headerPal['bgClass'];
        $headerClasses = $headerPal['headerClasses'];
        $headerTextOnBrand = $headerPal['textOnBrand']; // e.g. text-white or text-gray-900
        $headerTextSubtle = $headerPal['textSubtle']; // e.g. text-<hue>-100
    }
} else {
    $headerBg = $primary['bgClass'];
    $headerClasses = $primary['headerClasses'];
    $headerTextOnBrand = $primary['textOnBrand'];
    $headerTextSubtle = $primary['textSubtle'];
}

// Global Dark Mode Overwrites for Palettes
if ($isDark) {
    $applyDarkOverrides = function (&$pal) use ($neutralHue) {
        $pal['text700'] = "text-{$neutralHue}-200";
        $pal['text600'] = "text-{$neutralHue}-300";
        $pal['bg50'] = "bg-{$neutralHue}-800"; // Darken light backgrounds (fixes Sidebar Flashbang)
        $pal['ring100'] = "ring-{$neutralHue}-700";
        $pal['border200'] = "border-{$neutralHue}-700";
        // Also update nested groups if components use them
        $pal['bg']['50'] = $pal['bg50'];
        $pal['text']['600'] = $pal['text600'];
        $pal['text']['700'] = $pal['text700'];
        $pal['ring']['100'] = $pal['ring100'];
        $pal['border']['200'] = $pal['border200'];
    };

    $applyDarkOverrides($primary);
    $applyDarkOverrides($accent);
    $applyDarkOverrides($success);
    $applyDarkOverrides($warning);
    $applyDarkOverrides($danger);
    $applyDarkOverrides($info);
}

$radiusMap = [
    'none' => 'rounded-none',
    'sm' => 'rounded-sm',
    'md' => 'rounded-md',
    'lg' => 'rounded-lg',
    'xl' => 'rounded-xl',
    '2xl' => 'rounded-2xl',
    'full' => 'rounded-full',
];
$rounded = $radiusMap[$radiusKey] ?? 'rounded-md';

// ---------- return ----------
return [
    'theme' => [
        'name' => $primary['meta']['hue'],
        'base_shade' => $primary['meta']['shade'],
        'bg_base' => $primary['meta']['bg_base'],
        'text_base' => $primary['meta']['text_base'],
        'ring_base' => $primary['meta']['ring_base'],
        'hover_bg' => $primary['meta']['hover_bg'],
        'active_bg' => $primary['meta']['active_bg'],
        'focus_ring' => $primary['meta']['focus_ring'],
        'is_dark' => $isDark,
    ],

    'bg' => $primary['bg'],
    'text' => $primary['text'],
    'ring' => $primary['ring'],
    'border' => $primary['border'],
    'bgClass' => $primary['bgClass'],
    'bg50' => $primary['bg50'],
    'text600' => $primary['text600'],
    'text700' => $primary['text700'],
    'ring100' => $primary['ring100'],
    'border600' => $primary['border600'],
    'ring400' => $primary['ring400'],
    'focusRing400' => $primary['focusRing400'],
    'textClass' => $primary['textClass'],
    'textSubtle' => $primary['textSubtle'],
    'textOnBrand' => $primary['textOnBrand'],

    // Header exports (NEW)
    'headerBg' => $headerBg,
    'headerClasses' => $headerClasses,
    'headerTextOnBrand' => $headerTextOnBrand,
    'headerTextSubtle' => $headerTextSubtle,

    // Bundles
    'btn' => $primary['btn'],
    'btnGhost' => $primary['btnGhost'],
    'btnLink' => $primary['btnLink'],
    'chipSoft' => $primary['chipSoft'],
    'badgeSoft' => $primary['badgeSoft'],

    // Convenience
    'color' => $primary['color'],
    'hoverText600' => $primary['hoverText600'],
    'focusBorder500' => $primary['focusBorder500'],
    'focusRing200' => $primary['focusRing200'],
    'pressBg' => $primary['pressBg'],
    'pressRing' => $primary['pressRing'],
    'pressText' => $primary['pressText'],
    'pressBorder' => $primary['pressBorder'],
    'pressAll' => $primary['pressAll'],
    'segBase' => $primary['segBase'],

    'buttonBgColor' => $primary['buttonBgColor'],
    'buttonStrokeColor' => $primary['buttonStrokeColor'],
    'textColor' => $primary['textColor'],
    'brandBg' => $primary['brandBg'],

    // Extra palettes (exposed if you want to use elsewhere)
    'accent' => $accent,
    'success' => $success,
    'warning' => $warning,
    'danger' => $danger,
    'info' => $info,

    // Quick buttons
    'btnAccent' => $accent['btn'],
    'btnAccentGhost' => $accent['btnGhost'],
    'btnSuccess' => $success['btn'],
    'btnSuccessGhost' => $success['btnGhost'],
    'btnWarning' => $warning['btn'],
    'btnWarningGhost' => $warning['btnGhost'],
    'btnDanger' => $danger['btn'],
    'btnDangerGhost' => $danger['btnGhost'],
    'btnInfo' => $info['btn'],
    'btnInfoGhost' => $info['btnGhost'],

    'btnPrimaryOutline' => $primary['btnOutline'],
    'btnSuccessOutline' => $success['btnOutline'],
    'btnDangerOutline' => $danger['btnOutline'],
    'btnWarningOutline' => $warning['btnOutline'],
    'btnAccentOutline' => $accent['btnOutline'],
    'btnInfoOutline' => $info['btnOutline'],

    'neutral' => $neutral,
    'surface' => [
        'base' => $surfaceBase,
        'panel' => $surfacePanel,
        'card' => $surfaceCard,
        'muted' => $neutral['bgMuted'],
        'modal' => $surfaceModal,
        'modalHeader' => $modalHeaderBg,
    ],
    'rounded' => $rounded,

    'config' => [
        'source' => [
            'primary' => $primaryBg,
            'accent' => $accentBg,
            'status' => ['success' => $successBg, 'warning' => $warningBg, 'danger' => $dangerBg, 'info' => $infoBg],
            'neutral_hue' => $neutralHue,
            'surface' => $surfaceBase,
            'radius' => $radiusKey,
            'header' => $headerBgOverride,
            'is_dark' => $isDark,
        ],
    ],
];
