<?php
/**
 * Service: Media
 *
 * @package ESHOP
 */

class Media {

    static function checkUpload($attach) {
        if (!is_array($attach) || empty($attach)) {
            return '上传失败,未找到文件';
        }

        $fileName = isset($attach['name']) ? (string)$attach['name'] : '';
        $errorNum = isset($attach['error']) ? (int)$attach['error'] : 4;
        $fileSize = isset($attach['size']) ? (int)$attach['size'] : 0;

        if ($errorNum == 1) {
            return '文件大小超过PHP' . ini_get('upload_max_filesize') . '限制';
        }

        if (!$attach || $errorNum > 1) {
            return '上传失败,错误码：' . $errorNum;
        }

        if (self::hasUnsafeFileName($fileName)) {
            return '文件名包含非法字符';
        }

        // 检查类型和大小限制
//        $attType = User::haveEditPermission() ? Option::getAdminAttType() : Option::getAttType();
        $attType = User::haveEditPermission() ? Option::getAdminAttType() : ['gif', 'jpg', 'jpeg', 'png', 'webp', 'mp3', 'mp4'];
//        $maxSize = User::haveEditPermission() ? Option::getAdminAttMaxSize() : Option::getAttMaxSize();
        $maxSize = User::haveEditPermission() ? Option::getAdminAttMaxSize() : 1024 * 10 * 1024;
//        $maxSize = User::haveEditPermission() ? Option::getAdminAttMaxSize() : 1024 * 10;
        $detected = self::inspectUpload($attach);
        if (!empty($detected['error'])) {
            return $detected['error'];
        }

        $extension = $detected['extension'];
        if (!self::isAllowedExtension($extension, $attType)) {

            return '不能上传该类型文件' . $extension;
        }
        if ($fileSize > $maxSize) {
            return '文件太大了，系统限制上传：' . changeFileSize($maxSize);
        }
        return true;
    }

    static function getDetectedExtension($attach) {
        $detected = self::inspectUpload($attach);
        return empty($detected['extension']) ? getFileSuffix($attach['name'] ?? '') : $detected['extension'];
    }

    static function normalizeUploadName($fileName, $extension) {
        $baseName = pathinfo((string)$fileName, PATHINFO_FILENAME);
        $baseName = preg_replace('/[^A-Za-z0-9._-]+/', '_', $baseName);
        $baseName = trim((string)$baseName, '._-');
        if ($baseName === '') {
            $baseName = 'upload';
        }
        return $baseName . '.' . strtolower((string)$extension);
    }

    private static function hasUnsafeFileName($fileName) {
        $fileName = (string)$fileName;
        return $fileName === ''
            || preg_match('/[\x00-\x1F\/\\\\]/', $fileName)
            || stripos($fileName, '%00') !== false
            || preg_match('/(^|\\.)php[0-9a-z]*(\\.|$)/i', $fileName);
    }

    private static function inspectUpload($attach) {
        $tmpFile = isset($attach['tmp_name']) ? (string)$attach['tmp_name'] : '';
        if ($tmpFile === '' || !is_file($tmpFile) || !is_readable($tmpFile)) {
            return ['error' => '上传文件不存在或不可读'];
        }

        $mimeType = self::detectMimeType($tmpFile);
        $extension = self::extensionFromMime($mimeType);
        if ($extension === '') {
            return ['error' => '无法识别上传文件类型'];
        }

        if (self::isImageExtension($extension)) {
            $imageInfo = @getimagesize($tmpFile);
            if (empty($imageInfo) || empty($imageInfo['mime'])) {
                return ['error' => '图片文件头校验失败'];
            }
            $imageExtension = self::extensionFromMime($imageInfo['mime']);
            if ($imageExtension === '' || !self::isSameExtensionFamily($extension, $imageExtension)) {
                return ['error' => '图片文件头与MIME类型不一致'];
            }
            $mimeType = $imageInfo['mime'];
            $extension = $imageExtension;
        }

        return [
            'mime_type' => $mimeType,
            'extension' => $extension,
        ];
    }

    private static function detectMimeType($tmpFile) {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        if (!$finfo) {
            return '';
        }
        $mimeType = finfo_file($finfo, $tmpFile);
        return is_string($mimeType) ? strtolower($mimeType) : '';
    }

    private static function extensionFromMime($mimeType) {
        $mimeType = strtolower((string)$mimeType);
        $map = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/gif' => 'gif',
            'image/webp' => 'webp',
            'image/bmp' => 'bmp',
            'audio/mpeg' => 'mp3',
            'audio/mp3' => 'mp3',
            'video/mp4' => 'mp4',
            'video/webm' => 'webm',
            'video/x-matroska' => 'mkv',
            'video/x-msvideo' => 'avi',
            'application/zip' => 'zip',
            'application/x-zip-compressed' => 'zip',
            'application/x-7z-compressed' => '7z',
            'application/x-rar' => 'rar',
            'application/vnd.rar' => 'rar',
            'application/gzip' => 'gz',
            'application/x-gzip' => 'gz',
            'text/plain' => 'txt',
            'application/pdf' => 'pdf',
            'application/msword' => 'doc',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
            'application/vnd.ms-excel' => 'xls',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx',
            'application/vnd.ms-powerpoint' => 'ppt',
            'application/vnd.openxmlformats-officedocument.presentationml.presentation' => 'pptx',
        ];
        return $map[$mimeType] ?? '';
    }

    private static function isImageExtension($extension) {
        return in_array($extension, ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp'], true);
    }

    private static function isSameExtensionFamily($left, $right) {
        $normalize = function ($extension) {
            return $extension === 'jpeg' ? 'jpg' : $extension;
        };
        return $normalize($left) === $normalize($right);
    }

    private static function isAllowedExtension($extension, $allowedExtensions) {
        $extension = strtolower((string)$extension);
        $allowed = array_map('strtolower', array_map('trim', array_filter((array)$allowedExtensions)));
        if (in_array($extension, $allowed, true)) {
            return true;
        }
        return $extension === 'jpg' && in_array('jpeg', $allowed, true);
    }

    static function uploadRespond($ret, $isEditor, $isSuccess = false) {
        if ($isEditor) {
            exit(json_encode($ret));
        } else {
            if ($isSuccess) {
                header("HTTP/1.0 200 OK");
                exit($ret['message']);
            }
            header("HTTP/1.0 400 Bad Request");
            exit($ret['message']);
        }
    }

}
