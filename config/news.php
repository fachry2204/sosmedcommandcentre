<?php

// Indonesian news sources. Each source is either:
//  - type 'rss'   : an RSS 2.0 feed (Google News, BBC, Antara, publisher feeds)
//  - type 'gdelt' : the GDELT DOC 2.0 article list (JSON), an open global aggregator
// 'label' fixes the category of every item from that feed; when null, the category is
// guessed from the headline with 'keywords'. URLs marked "verify" were not confirmed
// from the development environment and must be checked on the server before relying on them.
return [
    'cache_minutes' => (int) env('NEWS_CACHE_MINUTES', 15),
    'sources' => [
        // Google News topics (Indonesia edition) — one feed per topic.
        ['key' => 'gn-nasional', 'outlet' => 'Google News', 'type' => 'rss', 'label' => 'Nasional', 'url' => 'https://news.google.com/rss/headlines/section/topic/NATION?hl=id&gl=ID&ceid=ID:id'],
        ['key' => 'gn-hiburan', 'outlet' => 'Google News', 'type' => 'rss', 'label' => 'Hiburan', 'url' => 'https://news.google.com/rss/headlines/section/topic/ENTERTAINMENT?hl=id&gl=ID&ceid=ID:id'],
        ['key' => 'gn-musik', 'outlet' => 'Google News', 'type' => 'rss', 'label' => 'Musik', 'url' => 'https://news.google.com/rss/search?q=musik+indonesia&hl=id&gl=ID&ceid=ID:id'],
        ['key' => 'gn-teknologi', 'outlet' => 'Google News', 'type' => 'rss', 'label' => 'Teknologi', 'url' => 'https://news.google.com/rss/headlines/section/topic/TECHNOLOGY?hl=id&gl=ID&ceid=ID:id'],
        ['key' => 'gn-olahraga', 'outlet' => 'Google News', 'type' => 'rss', 'label' => 'Olahraga', 'url' => 'https://news.google.com/rss/headlines/section/topic/SPORTS?hl=id&gl=ID&ceid=ID:id'],
        ['key' => 'gn-bisnis', 'outlet' => 'Google News', 'type' => 'rss', 'label' => 'Bisnis', 'url' => 'https://news.google.com/rss/headlines/section/topic/BUSINESS?hl=id&gl=ID&ceid=ID:id'],
        ['key' => 'gn-sains', 'outlet' => 'Google News', 'type' => 'rss', 'label' => 'Sains', 'url' => 'https://news.google.com/rss/headlines/section/topic/SCIENCE?hl=id&gl=ID&ceid=ID:id'],
        ['key' => 'gn-kesehatan', 'outlet' => 'Google News', 'type' => 'rss', 'label' => 'Kesehatan', 'url' => 'https://news.google.com/rss/headlines/section/topic/HEALTH?hl=id&gl=ID&ceid=ID:id'],
        ['key' => 'gn-dunia', 'outlet' => 'Google News', 'type' => 'rss', 'label' => 'Dunia', 'url' => 'https://news.google.com/rss/headlines/section/topic/WORLD?hl=id&gl=ID&ceid=ID:id'],

        // Publishers and other aggregators — category guessed from the headline.
        ['key' => 'bbc-id', 'outlet' => 'BBC News Indonesia', 'type' => 'rss', 'label' => null, 'url' => 'https://feeds.bbci.co.uk/indonesia/rss.xml'],
        ['key' => 'antara', 'outlet' => 'Antara', 'type' => 'rss', 'label' => null, 'url' => 'https://www.antaranews.com/rss/terkini.xml'], // verify
        ['key' => 'gdelt-id', 'outlet' => 'GDELT', 'type' => 'gdelt', 'label' => null, 'url' => 'https://api.gdeltproject.org/api/v2/doc/doc?query=sourcecountry:ID&mode=artlist&maxrecords=100&format=json&sort=datedesc'], // verify
    ],

    // Words in a headline that place it in a category (used when the source has no fixed label).
    'keywords' => [
        'Olahraga' => ['bola', 'liga', 'timnas', 'sepak', 'badminton', 'motogp', 'pertandingan', 'juara', 'atlet', 'olimpiade'],
        'Musik' => ['musik', 'lagu', 'album', 'konser', 'single', 'band', 'penyanyi', 'festival'],
        'Hiburan' => ['artis', 'film', 'sinetron', 'selebriti', 'drama', 'serial', 'komedi', 'nikah', 'cerai'],
        'Teknologi' => ['teknologi', 'aplikasi', 'ai', 'kecerdasan', 'gawai', 'smartphone', 'internet', 'siber', 'startup'],
        'Bisnis' => ['ekonomi', 'saham', 'rupiah', 'harga', 'investasi', 'bisnis', 'pasar', 'bank', 'pajak', 'ihsg'],
        'Kesehatan' => ['kesehatan', 'penyakit', 'vaksin', 'rumah sakit', 'obat', 'dokter', 'gizi'],
        'Sains' => ['sains', 'riset', 'penelitian', 'antariksa', 'luar angkasa', 'iklim', 'gempa', 'nasa'],
        'Dunia' => ['dunia', 'internasional', 'amerika', 'china', 'rusia', 'ukraina', 'gaza', 'israel', 'eropa'],
        'Nasional' => ['presiden', 'menteri', 'dpr', 'pemerintah', 'jakarta', 'polisi', 'pemilu', 'kpk', 'hukum', 'bmkg'],
    ],
];
