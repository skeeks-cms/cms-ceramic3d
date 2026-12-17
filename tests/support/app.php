<?php
/**
 * Web application of a local stand for package scripts (ROOT_DIR = the site root).
 * TEST_SITE_ID selects the site; default — the default site.
 */
define('ROOT_DIR', getenv('TEST_APP_ROOT') ?: '/app');
defined('YII_ENV') or define('YII_ENV', 'dev');
defined('YII_DEBUG') or define('YII_DEBUG', true);
require ROOT_DIR.'/vendor/skeeks/cms/bootstrap.php';
$config = new Yiisoft\Config\Config(new Yiisoft\Config\ConfigPaths(ROOT_DIR, 'config'), null, [Yiisoft\Config\Modifier\RecursiveMerge::groups('web', 'web-'.ENV, 'params', 'params-web-'.ENV)], 'params-web-'.ENV);
$c = $config->get($config->has('web-'.ENV) ? 'web-'.ENV : 'web');
$c['components']['request']['scriptFile'] = ROOT_DIR.'/frontend/web/index.php';
$c['components']['request']['scriptUrl'] = '/index.php';
$c['components']['request']['hostInfo'] = 'http://localhost';
$c['components']['user']['enableSession'] = false;
new yii\web\Application($c);
Yii::$app->errorHandler->unregister();
$siteId = (int)(getenv('TEST_SITE_ID') ?: 0);
$siteClass = Yii::$app->skeeks->siteClass;
$site = $siteId ? $siteClass::findOne($siteId) : $siteClass::find()->andWhere(['is_default' => 1])->one();
if (!$site) {
    throw new RuntimeException('Site not found.');
}
Yii::$app->skeeks->setSite($site);

$checks = 0;
function check($ok, $message) { global $checks; if (!$ok) { throw new RuntimeException('FAIL: '.$message); } ++$checks; }
