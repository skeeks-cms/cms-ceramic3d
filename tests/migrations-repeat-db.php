<?php
/**
 * The migration of the package on a SEPARATE MySQL database: an up stopped at any
 * statement resumes to the schema of one clean up, a repeated up changes nothing,
 * down returns the schema before it, and down refuses while projects or excluded
 * projects exist. Uses the interruption harness of skeeks/cms
 * (tests/support/migration-interrupt.php).
 *
 * The database (TEST_DB_NAME, skeeks_c3d_mig by default) gets empty copies of the
 * referenced tables from the stand database (TEST_DB_SOURCE, skeeks_local) and is
 * dropped at the end. The stand database is never changed.
 *
 *   CERAMIC3D_STAND=local php tests/migrations-repeat-db.php
 *   TEST_DB_HOST (db), TEST_DB_USER (root), TEST_DB_PASSWORD (root)
 */
if (getenv('CERAMIC3D_STAND') !== 'local') {
    throw new RuntimeException('Set CERAMIC3D_STAND=local.');
}
$root = getenv('TEST_APP_ROOT') ?: '/app';
require $root.'/vendor/autoload.php';
require $root.'/vendor/yiisoft/yii2/Yii.php';
$harness = require $root.'/vendor/skeeks/cms/tests/support/migration-interrupt.php';
$host = getenv('TEST_DB_HOST') ?: 'db';
$user = getenv('TEST_DB_USER') ?: 'root';
$password = getenv('TEST_DB_PASSWORD') ?: 'root';
$name = getenv('TEST_DB_NAME') ?: 'skeeks_c3d_mig';
$source = getenv('TEST_DB_SOURCE') ?: 'skeeks_local';
if ($name === $source) {
    throw new RuntimeException('The test database must not be the stand database.');
}

$class = 'm261217_120000__create_tables__ceramic3d';
$tables = ['ceramic3d_project', 'ceramic3d_project_media', 'ceramic3d_project_item', 'ceramic3d_excluded', 'ceramic3d_sync_state'];
$copy = ['cms_site', 'cms_user', 'cms_content_element', 'cms_storage_file', 'shop_product'];

$server = new PDO('mysql:host='.$host, $user, $password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$server->exec("DROP DATABASE IF EXISTS `$name`; CREATE DATABASE `$name` CHARACTER SET utf8mb4");
$fail = 0;
$expect = static function (bool $ok, string $what) use (&$fail) { $fail += $ok ? 0 : 1; echo ($ok ? 'ok    ' : 'FAIL  ').$what."\n"; };
try {
    foreach ($copy as $table) {
        $server->exec("CREATE TABLE `$name`.`$table` LIKE `$source`.`$table`");
    }
    new yii\console\Application(['id' => 'c3d-mig', 'basePath' => $root, 'components' => ['db' => [
        'class' => yii\db\Connection::class, 'dsn' => 'mysql:host='.$host.';dbname='.$name, 'username' => $user, 'password' => $password, 'charset' => 'utf8mb4']]]);
    $db = Yii::$app->db;
    require_once dirname(__DIR__).'/src/migrations/'.$class.'.php';

    $harness->check($db, $class, $tables, $expect);

    // Down refuses while data users made exists, before any DDL.
    $harness->run($db, $class, 'safeUp');
    $schema = $harness->snapshot($db, $tables);
    $db->createCommand('SET FOREIGN_KEY_CHECKS = 0')->execute();
    $db->createCommand()->insert('ceramic3d_excluded', ['cms_site_id' => 1, 'gallery_id' => str_repeat('a', 8).'-0000-4000-8000-'.str_repeat('0', 12)])->execute();
    $error = $harness->run($db, $class, 'safeDown');
    $expect($error !== null && strpos($error, 'исключённые проекты') !== false && $harness->snapshot($db, $tables) === $schema, 'excluded projects: rollback refused, schema stays');
    $db->createCommand()->delete('ceramic3d_excluded')->execute();
    $db->createCommand()->insert('ceramic3d_project', ['id' => 1, 'cms_site_id' => 1, 'gallery_id' => 'g', 'project_id' => 'p', 'status' => 'published'])->execute();
    $error = $harness->run($db, $class, 'safeDown');
    $expect($error !== null && strpos($error, 'проекты Ceramic3D') !== false, 'projects: rollback refused');
    $db->createCommand()->delete('ceramic3d_project')->execute();
    $error = $harness->run($db, $class, 'safeDown');
    $expect($error === null && !$db->getTableSchema('ceramic3d_project', true), 'no data: rollback drops the tables');
} finally {
    if (isset($db)) {
        $db->close();
    }
    $server->exec("DROP DATABASE IF EXISTS `$name`");
}
echo $fail ? "FAILED: $fail\n" : "OK\n";
exit($fail ? 1 : 0);
