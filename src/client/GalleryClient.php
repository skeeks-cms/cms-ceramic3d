<?php
/**
 * @link https://cms.skeeks.com/
 * @copyright Copyright (c) 2010 SkeekS
 * @license https://cms.skeeks.com/license/
 */

namespace skeeks\cms\ceramic3d\client;

use yii\base\BaseObject;
use yii\httpclient\Client;

/**
 * Чтение галереи проектов Ceramic3D (Presales External API).
 *
 * Ключ Ceramic3D широкий: кроме галереи он открывает клиентов и сделки CRM
 * салона и запись в них. Поэтому клиент умеет только GET-запросы из
 * закрытого списка путей галереи; любой другой путь — ошибка до запроса.
 * Ключ уходит только в заголовок `X-Api-Key` и не попадает в тексты ошибок.
 */
class GalleryClient extends BaseObject
{
    const BASE_URL = 'https://crm.ceramic3d.com/api/presales/external';

    /** Пути, которые решение имеет право читать. */
    const ALLOWED_PATHS = [
        '#^/gallery-project/news$#',
        '#^/gallery-project/[0-9a-f-]{36}$#',
        '#^/project-pano$#',
        '#^/project-photo$#',
        '#^/project-item$#',
        '#^/reference/room-type$#',
    ];

    /** Наибольший размер страницы изменений по документации API. */
    const NEWS_LIMIT = 100;

    /** @var string */
    public $apiKey;

    /** @var string */
    public $baseUrl = self::BASE_URL;

    /** @var int */
    public $timeout = 30;

    /** @var Client|null подменяется в тестах */
    public $httpClient;

    /**
     * Изменения галереи после ревизии (без неё — с начала).
     *
     * @return array{items: array, last_revision: string}
     */
    public function news(?string $afterRevision = null, int $limit = self::NEWS_LIMIT): array
    {
        $query = ['limit' => max(1, min(self::NEWS_LIMIT, $limit))];
        if ($afterRevision !== null && $afterRevision !== '') {
            self::assertUuid($afterRevision);
            $query['after_revision'] = $afterRevision;
        }
        $data = $this->get('/gallery-project/news', $query);
        if (!isset($data['items']) || !is_array($data['items']) || !isset($data['last_revision']) || !is_string($data['last_revision'])) {
            throw new GalleryApiException('Ceramic3D вернул изменения галереи в неожиданном виде.');
        }
        self::assertUuid($data['last_revision']);

        return $data;
    }

    public function galleryProject(string $galleryId): array
    {
        self::assertUuid($galleryId);
        $data = $this->get('/gallery-project/'.$galleryId);
        if (!isset($data['id'], $data['project']) || !is_array($data['project'])) {
            throw new GalleryApiException('Ceramic3D вернул проект галереи в неожиданном виде.');
        }

        return $data;
    }

    public function panos(string $projectId): array
    {
        return $this->items('/project-pano', $projectId);
    }

    public function photos(string $projectId): array
    {
        return $this->items('/project-photo', $projectId);
    }

    public function projectItems(string $projectId): array
    {
        return $this->items('/project-item', $projectId);
    }

    /** @return array value => русское название */
    public function roomTypes(): array
    {
        $data = $this->get('/reference/room-type');
        $result = [];
        foreach ((array)($data['items'] ?? []) as $row) {
            if (isset($row['value'], $row['name'])) {
                $result[(string)$row['value']] = (string)$row['name'];
            }
        }

        return $result;
    }

    protected function items(string $path, string $projectId): array
    {
        self::assertUuid($projectId);
        $data = $this->get($path, ['project_id' => $projectId]);
        if (!isset($data['items']) || !is_array($data['items'])) {
            throw new GalleryApiException('Ceramic3D вернул данные проекта в неожиданном виде.');
        }

        return $data['items'];
    }

    public static function assertUuid(string $value): void
    {
        if (!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $value)) {
            throw new GalleryApiException('Ceramic3D: недопустимый идентификатор.');
        }
    }

    public static function isAllowedPath(string $path): bool
    {
        foreach (self::ALLOWED_PATHS as $pattern) {
            if (preg_match($pattern, $path)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Готовый запрос без отправки (по нему проверяется формат в тестах).
     */
    public function createRequest(string $path, array $query = [])
    {
        if (!self::isAllowedPath($path)) {
            throw new GalleryApiException('Запрос к Ceramic3D вне галереи проектов запрещён: '.$path);
        }
        if (!is_string($this->apiKey) || $this->apiKey === '') {
            throw new GalleryApiException('Ключ API Ceramic3D не задан.');
        }
        $client = $this->httpClient ?: new Client(['transport' => \yii\httpclient\CurlTransport::class]);

        return $client->createRequest()
            ->setMethod('GET')
            ->setUrl($this->baseUrl.$path.($query ? '?'.http_build_query($query) : ''))
            ->setHeaders(['X-Api-Key' => $this->apiKey, 'Accept' => 'application/json'])
            ->setOptions(['timeout' => $this->timeout, 'connectTimeout' => 10]);
    }

    protected function get(string $path, array $query = []): array
    {
        $request = $this->createRequest($path, $query);
        try {
            $response = $request->send();
        } catch (\Throwable $e) {
            throw new GalleryApiException('Ceramic3D не ответил на запрос '.$path.'.', 0, null, true);
        }
        $code = (int)$response->statusCode;
        if ($code === 401 || $code === 403) {
            throw new GalleryApiException('Ceramic3D отклонил ключ API (HTTP '.$code.'). Проверьте ключ в настройках решения.', $code);
        }
        if ($code === 429 || $code >= 500) {
            throw new GalleryApiException('Ceramic3D временно недоступен (HTTP '.$code.') на запросе '.$path.'.', $code, null, true);
        }
        if ($code !== 200) {
            throw new GalleryApiException('Ceramic3D ответил HTTP '.$code.' на запрос '.$path.'.', $code);
        }
        $data = json_decode((string)$response->content, true);
        if (!is_array($data)) {
            throw new GalleryApiException('Ceramic3D вернул не JSON на запрос '.$path.'.', $code);
        }

        return $data;
    }
}
