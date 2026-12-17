<?php
/**
 * Общая конфигурация решения «Готовые проекты из Ceramic3D» (web и console).
 *
 * Ключ шифрования ключа API: params['cms-ceramic3d']['secretKey'] или переменная
 * окружения CMS_CERAMIC3D_SECRET_KEY; без них — вывод из cookieValidationKey
 * сайта (params['request']['cookieValidationKey']). Значения передаются только
 * в компонент и не копируются в Yii::$app->params.
 */
$secretKey = $params['cms-ceramic3d']['secretKey'] ?? null;
if (!is_string($secretKey) || $secretKey === '') {
    $secretKey = getenv('CMS_CERAMIC3D_SECRET_KEY') ?: null;
}
$fallbackKeySource = $params['request']['cookieValidationKey'] ?? null;

$config = [
    'bootstrap' => [\skeeks\cms\ceramic3d\Bootstrap::class],

    'components' => [
        'ceramic3d' => [
            'class' => \skeeks\cms\ceramic3d\Ceramic3dComponent::class,
            'secretKey' => $secretKey,
            'fallbackKeySource' => $fallbackKeySource,
        ],

        'jobQueueFactory' => ['queues' => ['ceramic3d' => []]],
        'jobRegistry' => ['types' => [
            \skeeks\cms\ceramic3d\jobs\SyncJobHandler::TYPE => [
                'type' => \skeeks\cms\ceramic3d\jobs\SyncJobHandler::TYPE,
                'title' => 'Готовые проекты Ceramic3D: загрузка',
                'handler' => \skeeks\cms\ceramic3d\jobs\SyncJobHandler::class,
                'queue' => 'ceramic3d',
                'permission' => \skeeks\cms\rbac\CmsManager::PERMISSION_ROLE_ADMIN_ACCESS,
                'overlapPolicy' => 'skip',
                'resourceKey' => [\skeeks\cms\ceramic3d\jobs\SyncJobHandler::class, 'resource'],
                'dedupKey' => [\skeeks\cms\ceramic3d\jobs\SyncJobHandler::class, 'key'],
                'timeout' => 3600,
                'leaseSeconds' => 300,
                'maxAttempts' => 3,
                'idempotent' => true,
            ],
        ]],

    ],
];

// Расписание необязательно: регистрация ничего не создаёт, cmsAgent/init применяет его.
if (class_exists(\skeeks\cms\agent\CmsAgentComponent::class)) {
    $config['components']['cmsAgent']['jobs'][\skeeks\cms\ceramic3d\jobs\SyncJobHandler::TYPE] = [
        'jobType' => \skeeks\cms\ceramic3d\jobs\SyncJobHandler::TYPE,
        'name' => 'Готовые проекты Ceramic3D: загрузка из галереи',
        'interval' => 3600,
    ];
}

return $config;
