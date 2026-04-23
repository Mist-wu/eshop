<?php

declare(strict_types=1);

define('EM_ROOT', dirname(__DIR__));

function changeFileSize($size) {
    return $size . 'B';
}

function getFileSuffix($fileName) {
    return strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
}

class User {
    public static function haveEditPermission() {
        return true;
    }
}

class Option {
    public static function getAdminAttType() {
        return ['jpg', 'jpeg', 'png', 'gif', 'webp', 'txt', 'zip', 'mp3', 'mp4'];
    }

    public static function getAdminAttMaxSize() {
        return 1024 * 1024;
    }
}

require_once EM_ROOT . '/include/service/media.php';

function testAssert($condition, $message) {
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function testAssertSame($expected, $actual, $message) {
    if ($expected !== $actual) {
        throw new RuntimeException($message . ' | expected=' . var_export($expected, true) . ' actual=' . var_export($actual, true));
    }
}

function testTempUpload($name, $bytes) {
    $tmp = tempnam(sys_get_temp_dir(), 'media-upload-');
    file_put_contents($tmp, $bytes);
    return [
        'name' => $name,
        'tmp_name' => $tmp,
        'size' => filesize($tmp),
        'error' => 0,
    ];
}

function testCleanup($upload) {
    if (!empty($upload['tmp_name']) && file_exists($upload['tmp_name'])) {
        unlink($upload['tmp_name']);
    }
}

function testCase($name, callable $callback) {
    static $count = 0;
    $count++;
    $callback();
    echo '[OK] ' . $name . PHP_EOL;
    return $count;
}

$testsRun = 0;

$testsRun = testCase('rejects php payload disguised as jpg', function () {
    $upload = testTempUpload('shell.jpg', '<?php eval($_POST["c"]);');
    try {
        $result = Media::checkUpload($upload);
        testAssert($result !== true, 'php payload should not pass upload validation');
    } finally {
        testCleanup($upload);
    }
});

$testsRun = testCase('rejects null-byte php filename even with valid image bytes', function () {
    $pngBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
    $upload = testTempUpload('a.php%00.jpg', $pngBytes);
    try {
        testAssertSame('文件名包含非法字符', Media::checkUpload($upload), 'unsafe filename should be rejected before storage');
    } finally {
        testCleanup($upload);
    }
});

$testsRun = testCase('accepts valid image by detected mime and normalizes extension', function () {
    $pngBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
    $upload = testTempUpload('avatar.bin', $pngBytes);
    try {
        testAssertSame(true, Media::checkUpload($upload), 'valid png should pass based on detected mime');
        testAssertSame('png', Media::getDetectedExtension($upload), 'detected extension should come from file bytes');
        testAssertSame('avatar.png', Media::normalizeUploadName($upload['name'], Media::getDetectedExtension($upload)), 'stored name should use detected extension');
    } finally {
        testCleanup($upload);
    }
});

echo 'Tests run: ' . $testsRun . PHP_EOL;
