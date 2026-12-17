<?php
/**
 * @link https://cms.skeeks.com/
 * @copyright Copyright (c) 2010 SkeekS
 * @license https://cms.skeeks.com/license/
 */

namespace skeeks\cms\ceramic3d\sync;

use skeeks\cms\models\CmsStorageFile;
use yii\base\BaseObject;
use yii\helpers\FileHelper;

/**
 * Скачивание картинок проекта в хранилище сайта.
 *
 * Адреса приходят из ответа API, поэтому скачиваются только https-адреса
 * хранилищ Ceramic3D (без ключа), с ограничением размера и проверкой, что
 * это действительно картинка.
 */
class MediaFetcher extends BaseObject
{
    /** Хосты файлов Ceramic3D (сам хост или его поддомен). */
    public $allowedHosts = ['storage.yandexcloud.net', 'ceramic3d.ru', 'ceramic3d.com'];

    /** @var int наибольший размер файла */
    public $maxBytes = 80 * 1024 * 1024;

    /** @var int */
    public $timeout = 180;

    public function isAllowedUrl(string $url): bool
    {
        $parts = parse_url($url);
        if (!$parts || ($parts['scheme'] ?? '') !== 'https' || empty($parts['host']) || isset($parts['user']) || isset($parts['port'])) {
            return false;
        }
        $host = strtolower($parts['host']);
        foreach ($this->allowedHosts as $allowed) {
            if ($host === $allowed || substr($host, -strlen('.'.$allowed)) === '.'.$allowed) {
                return true;
            }
        }

        return false;
    }

    /**
     * ETag файла (HEAD). null — сервер его не дал или не ответил: тогда файл
     * считается неизменным, если уже скачан.
     */
    public function etag(string $url): ?string
    {
        if (!$this->isAllowedUrl($url)) {
            return null;
        }
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_NOBODY => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
        ]);
        $headers = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        if (!is_string($headers) || $code !== 200) {
            return null;
        }
        if (preg_match('/^etag:\s*(.+)$/mi', $headers, $m)) {
            return mb_substr(trim($m[1]), 0, 128);
        }

        return null;
    }

    /**
     * Скачать картинку и положить в хранилище сайта.
     *
     * @return array{file: CmsStorageFile, etag: ?string}
     */
    public function store(string $url, int $siteId, string $name): array
    {
        if (!$this->isAllowedUrl($url)) {
            throw new \RuntimeException('Адрес картинки вне хранилища Ceramic3D: '.$this->safeUrl($url));
        }
        $dir = \Yii::getAlias('@runtime/ceramic3d');
        FileHelper::createDirectory($dir);
        $tmp = $dir.'/'.bin2hex(random_bytes(12));
        $fp = fopen($tmp, 'wb');
        if (!$fp) {
            throw new \RuntimeException('Не удалось создать временный файл.');
        }
        $etag = null;
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_FILE => $fp,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_TIMEOUT => $this->timeout,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_MAXFILESIZE => $this->maxBytes,
            CURLOPT_NOPROGRESS => false,
            CURLOPT_PROGRESSFUNCTION => function ($ch, $total, $downloaded) {
                return $downloaded > $this->maxBytes ? 1 : 0;
            },
            CURLOPT_HEADERFUNCTION => function ($ch, $line) use (&$etag) {
                if (stripos($line, 'etag:') === 0) {
                    $etag = mb_substr(trim(substr($line, 5)), 0, 128);
                }
                return strlen($line);
            },
        ]);
        $ok = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        fclose($fp);

        try {
            if ($code === 403 || $code === 404) {
                throw new MediaMissingException('Картинки нет у Ceramic3D: '.$this->safeUrl($url).' (HTTP '.$code.').');
            }
            if ($ok === false || $code !== 200) {
                throw new \RuntimeException('Не удалось скачать картинку '.$this->safeUrl($url).' (HTTP '.$code.').');
            }
            $info = @getimagesize($tmp);
            $types = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];
            if (!$info || !isset($types[$info[2]])) {
                throw new \RuntimeException('По адресу '.$this->safeUrl($url).' не картинка JPEG, PNG или WebP.');
            }
            $path = $tmp.'.'.$types[$info[2]];
            rename($tmp, $path);
            $tmp = $path;

            /** @var CmsStorageFile $file */
            $file = \Yii::$app->storage->upload($path, [
                'cms_site_id' => $siteId,
                'original_name' => mb_substr($name, 0, 200).'.'.$types[$info[2]],
            ]);
        } finally {
            if (is_file($tmp)) {
                @unlink($tmp);
            }
        }

        return ['file' => $file, 'etag' => $etag];
    }

    /** Адрес для сообщений: без строки запроса. */
    public function safeUrl(string $url): string
    {
        $pos = strpos($url, '?');

        return $pos === false ? $url : substr($url, 0, $pos).'?…';
    }
}
