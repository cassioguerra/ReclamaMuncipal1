<?php

// Em produção NÃO defina YII_DEBUG/YII_ENV: o padrão é seguro (debug desligado).
// Para desenvolvimento local, defina as variáveis de ambiente YII_DEBUG=1 e YII_ENV=dev.
$debug = filter_var(getenv('YII_DEBUG') ?: '0', FILTER_VALIDATE_BOOLEAN);
defined('YII_DEBUG') or define('YII_DEBUG', $debug);
defined('YII_ENV') or define('YII_ENV', getenv('YII_ENV') ?: 'prod');

require __DIR__ . '/../vendor/autoload.php';
require __DIR__ . '/../vendor/yiisoft/yii2/Yii.php';

$config = require __DIR__ . '/../config/web.php';

(new yii\web\Application($config))->run();
