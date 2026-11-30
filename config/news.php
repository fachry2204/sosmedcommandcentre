<?php

// Indonesian news from Google News RSS (hl=id, gl=ID). Each feed is one topic.
// Labels are shown to users; keys are stable identifiers.
return [
    'cache_minutes' => (int) env('NEWS_CACHE_MINUTES', 15),
    'feeds' => [
        ['key' => 'nasional', 'label' => 'Nasional', 'url' => 'https://news.google.com/rss/headlines/section/topic/NATION?hl=id&gl=ID&ceid=ID:id'],
        ['key' => 'hiburan', 'label' => 'Hiburan', 'url' => 'https://news.google.com/rss/headlines/section/topic/ENTERTAINMENT?hl=id&gl=ID&ceid=ID:id'],
        ['key' => 'musik', 'label' => 'Musik', 'url' => 'https://news.google.com/rss/search?q=musik+indonesia&hl=id&gl=ID&ceid=ID:id'],
        ['key' => 'teknologi', 'label' => 'Teknologi', 'url' => 'https://news.google.com/rss/headlines/section/topic/TECHNOLOGY?hl=id&gl=ID&ceid=ID:id'],
        ['key' => 'olahraga', 'label' => 'Olahraga', 'url' => 'https://news.google.com/rss/headlines/section/topic/SPORTS?hl=id&gl=ID&ceid=ID:id'],
        ['key' => 'bisnis', 'label' => 'Bisnis', 'url' => 'https://news.google.com/rss/headlines/section/topic/BUSINESS?hl=id&gl=ID&ceid=ID:id'],
        ['key' => 'sains', 'label' => 'Sains', 'url' => 'https://news.google.com/rss/headlines/section/topic/SCIENCE?hl=id&gl=ID&ceid=ID:id'],
        ['key' => 'kesehatan', 'label' => 'Kesehatan', 'url' => 'https://news.google.com/rss/headlines/section/topic/HEALTH?hl=id&gl=ID&ceid=ID:id'],
        ['key' => 'dunia', 'label' => 'Dunia', 'url' => 'https://news.google.com/rss/headlines/section/topic/WORLD?hl=id&gl=ID&ceid=ID:id'],
    ],
];
