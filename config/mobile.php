<?php

return [
    'android' => [
        'latest_version' => (string) env('MOBILE_ANDROID_LATEST_VERSION', '0.0.17'),
        'latest_version_code' => (int) env('MOBILE_ANDROID_LATEST_VERSION_CODE', 10019),
        'min_version_code' => (int) env('MOBILE_ANDROID_MIN_VERSION_CODE', 10018),
        'force_update' => (bool) env('MOBILE_ANDROID_FORCE_UPDATE', false),
        'download_url' => (string) env('MOBILE_ANDROID_DOWNLOAD_URL', 'https://play.google.com/store/apps/details?id=com.netkasir.app'),
        'release_notes' => (string) env('MOBILE_ANDROID_RELEASE_NOTES', 'Penambahan fitur Tingkatan Harga (GrabFood, GoFood, dll.) dan manajemen kasir.'),
    ],
    'ios' => [
        'latest_version' => (string) env('MOBILE_IOS_LATEST_VERSION', env('MOBILE_ANDROID_LATEST_VERSION', '0.0.17')),
        'latest_version_code' => (int) env('MOBILE_IOS_LATEST_VERSION_CODE', env('MOBILE_ANDROID_LATEST_VERSION_CODE', 10019)),
        'min_version_code' => (int) env('MOBILE_IOS_MIN_VERSION_CODE', env('MOBILE_ANDROID_MIN_VERSION_CODE', 10018)),
        'force_update' => (bool) env('MOBILE_IOS_FORCE_UPDATE', false),
        'download_url' => (string) env('MOBILE_IOS_DOWNLOAD_URL', 'https://play.google.com/store/apps/details?id=com.netkasir.app'),
        'release_notes' => (string) env('MOBILE_IOS_RELEASE_NOTES', env('MOBILE_ANDROID_RELEASE_NOTES', 'Penambahan fitur Tingkatan Harga (GrabFood, GoFood, dll.) dan manajemen kasir.')),
    ],
];
