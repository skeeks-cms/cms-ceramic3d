<?php
/**
 * @link https://cms.skeeks.com/
 * @copyright Copyright (c) 2010 SkeekS
 * @license https://cms.skeeks.com/license/
 */

namespace skeeks\cms\ceramic3d\assets;

use yii\web\AssetBundle;

/**
 * Панорама 360° на странице проекта: Pannellum и переключатель панорам.
 */
class PanoAsset extends AssetBundle
{
    public $sourcePath = '@skeeks/cms/ceramic3d/assets/src';
    public $js = ['pano.js'];
    public $depends = [
        PannellumAsset::class,
        ProjectAsset::class,
    ];
}
