<?php
/**
 * Stand only: prepare a site for the solution and store the Ceramic3D key from STDIN.
 *   <key on stdin> | CERAMIC3D_STAND=local TEST_SITE_ID=6 php tests/stand-setup.php
 * The key is read from STDIN, never from arguments or files, and is not printed.
 */
if (getenv('CERAMIC3D_STAND') !== 'local') {
    throw new RuntimeException('Set CERAMIC3D_STAND=local.');
}
require __DIR__.'/support/app.php';

use skeeks\cms\ceramic3d\Ceramic3dComponent;
use skeeks\cms\ceramic3d\Installer;

$key = trim((string)stream_get_contents(STDIN));
$settings = Yii::$app->ceramic3d->forSite($site);
$result = (new Installer())->install($site, $settings);
echo 'content #'.$result['content']->id.', tree #'.$result['tree']->id.' '.$result['tree']->dir.'; created: '.implode(', ', $result['created'] ?: ['nothing'])."\n";

if ($key !== '') {
    $settings = Yii::$app->ceramic3d->forSite($site);
    $settings->override = $site->is_default ? Ceramic3dComponent::OVERRIDE_DEFAULT : Ceramic3dComponent::OVERRIDE_SITE;
    $settings->api_key = $key;
    if (!$settings->save(true, ['api_key', 'api_key_encrypted', 'api_key_fingerprint'])) {
        throw new RuntimeException('Key not saved: '.implode('; ', $settings->getFirstErrors()));
    }
    $fresh = Yii::$app->ceramic3d->forSite($site);
    echo 'key state: '.$fresh->getKeyState().', fingerprint '.$fresh->api_key_fingerprint."\n";
}
