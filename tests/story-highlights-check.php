<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$checks = [
    'public/index.php' => [
        'story_highlights',
        'r6-stories-track',
        'r6StoryModal',
        '/assets/css/story-highlights.css',
        '/assets/js/story-highlights.js',
    ],
    'public/assets/css/story-highlights.css' => [
        '.r6-story-ring',
        'border-radius:50%',
        '.r6-story-modal-box',
        'aspect-ratio:9/16',
        '.r6-story-modal-media video',
        '.r6-stories-track.is-centered',
    ],
    'public/assets/js/story-highlights.js' => [
        'safeHttpUrl',
        'media.autoplay = true',
        'event.key === \'Escape\'',
        'event.key === \'ArrowLeft\'',
        'touchstart',
        'replaceChildren',
        'imageDuration = 5000',
        'finishCurrentStory',
        'r6-story-progress-fill',
    ],
    'public/admin/stories.php' => [
        'require_admin()',
        'verify_csrf()',
        'story_highlights',
        'UPLOAD_ERR_OK',
        'media_path',
    ],
    'database/074_story_highlights.sql' => [
        'CREATE TABLE IF NOT EXISTS `story_highlights`',
        '`media_type`',
        '`starts_at`',
        '`ends_at`',
    ],
];

$failures = [];
foreach ($checks as $relative => $needles) {
    $path = $root . '/' . $relative;
    if (!is_file($path)) {
        $failures[] = "Missing file: {$relative}";
        continue;
    }
    $content = file_get_contents($path);
    foreach ($needles as $needle) {
        if (!str_contains($content, $needle)) {
            $failures[] = "Missing expected marker in {$relative}: {$needle}";
        }
    }
}

if ($failures) {
    fwrite(STDERR, implode(PHP_EOL, $failures) . PHP_EOL);
    exit(1);
}

echo "Homepage story highlights checks passed." . PHP_EOL;
