<?php
declare(strict_types=1);
/** پالت مرجع: سطوح مشترک سرمه‌ای و سه تأکید بنفش، سبزآبی و نارنجی؛ کلیدهای قبلی سازگار می‌مانند. */
$themes = [];
$accents = [
    'violet' => ['بنفش مرجع', '#7956ED', '#9561FF'],
    'green' => ['سبزآبی مرجع', '#13846D', '#25B995'],
    'momentum' => ['نارنجی مرجع', '#CB5C1F', '#FF8B46'],
];
foreach ($accents as $key => [$title, $main, $accent]) {
    foreach (['light' => 'روشن', 'dark' => 'تیره'] as $mode => $label) {
        $light = $mode === 'light';
        $themes[$key . '-' . $mode] = [
            'title' => $title . ' — ' . $label,
            'desc' => 'طراحی مرجع با تأکید ' . $title . '، ' . $label,
            'mode' => $mode,
            'meta' => $light ? '#EDF1F6' : '#252C3E',
            'palette' => $light ? ['#0C1926', $main, $accent, '#FFFFFF', '#EDF1F6'] : ['#0C1926', $main, $accent, '#142B40', '#252C3E'],
            'preview' => $light ? ['#EDF1F6', '#F9FBFD', '#FFFFFF', $main] : ['#252C3E', '#0C1926', '#142B40', $accent],
        ];
    }
}
return $themes;
