<?php

$params = require __DIR__ . '/params.php';
$db = require __DIR__ . '/db.php';

$config = [
    'id' => 'basic',
    'basePath' => dirname(__DIR__),
    'bootstrap' => ['log'],
    'aliases' => [
        '@bower' => '@vendor/bower-asset',
        '@npm'   => '@vendor/npm-asset',
    ],
    'language' => 'pt-BR',
    // Cabeçalhos de segurança em toda resposta (sem CSP por enquanto: as páginas usam scripts inline)
    'on beforeRequest' => function () {
        Yii::$app->response->on(\yii\web\Response::EVENT_BEFORE_SEND, function ($event) {
            $h = $event->sender->headers;
            $h->set('X-Frame-Options', 'SAMEORIGIN');
            $h->set('X-Content-Type-Options', 'nosniff');
            $h->set('Referrer-Policy', 'strict-origin-when-cross-origin');
            $h->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
        });
    },
    'components' => [
        'request' => [
            // O Apache recebe o tráfego por um proxy local (Render): confia no cabeçalho
            // X-Forwarded-For só quando a conexão vem desse proxy, para obter o IP real do cliente.
            'trustedHosts' => ['127.0.0.1', '::1'],
            'ipHeaders'    => ['X-Forwarded-For'],
            // Defina COOKIE_VALIDATION_KEY no servidor (string aleatória longa). Nunca versione a chave real.
            'cookieValidationKey' => getenv('COOKIE_VALIDATION_KEY') ?: (YII_ENV_PROD
                ? (function () { throw new \yii\base\InvalidConfigException('Defina a variável de ambiente COOKIE_VALIDATION_KEY.'); })()
                : 'chave-somente-para-desenvolvimento-local'),
        ],
        'cache' => [
            'class' => 'yii\caching\FileCache',
        ],
        'user' => [
            'identityClass' => 'app\models\Cidadao',
            'enableAutoLogin' => true,
        ],
        'errorHandler' => [
            'class' => 'app\components\ErrorHandler',
            'errorAction' => 'site/error',
        ],
        'log' => [
            'traceLevel' => YII_DEBUG ? 3 : 0,
            'targets' => [
                [
                    'class' => 'yii\log\FileTarget',
                    'levels' => ['error', 'warning'],
                ],
            ],
        ],
        'db' => $db,
        /*
        'urlManager' => [
            'enablePrettyUrl' => true,
            'showScriptName' => false,
            'rules' => [
            ],
        ],
        */
    ],
    'params' => $params,
];

if (YII_ENV_DEV) {
    // configuration adjustments for 'dev' environment
    $config['bootstrap'][] = 'debug';
    $config['modules']['debug'] = [
        'class' => 'yii\debug\Module',
        // uncomment the following to add your IP if you are not connecting from localhost.
        //'allowedIPs' => ['127.0.0.1', '::1'],
    ];

    $config['bootstrap'][] = 'gii';
    $config['modules']['gii'] = [
        'class' => 'yii\gii\Module',
        // uncomment the following to add your IP if you are not connecting from localhost.
        //'allowedIPs' => ['127.0.0.1', '::1'],
    ];
}

return $config;
