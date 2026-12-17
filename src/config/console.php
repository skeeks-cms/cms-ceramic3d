<?php
return [
    'controllerMap' => [
        'migrate' => [
            'migrationPath' => [
                '@skeeks/cms/ceramic3d/migrations',
            ],
        ],
    ],
    'modules' => [
        'ceramic3d' => [
            'class' => \skeeks\cms\ceramic3d\Ceramic3dModule::class,
            'controllerNamespace' => 'skeeks\cms\ceramic3d\console\controllers',
        ],
    ],
];
