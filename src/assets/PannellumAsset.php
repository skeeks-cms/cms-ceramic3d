<?php
/**
 * @link https://cms.skeeks.com/
 * @copyright Copyright (c) 2010 SkeekS
 * @license https://cms.skeeks.com/license/
 */

namespace skeeks\cms\ceramic3d\assets;

use yii\web\AssetBundle;

/**
 * Просмотрщик сферических панорам Pannellum (MIT), npm-asset/pannellum.
 * Подключается только на странице проекта.
 */
class PannellumAsset extends AssetBundle
{
    public $sourcePath = '@npm/pannellum/build';
    public $css = ['pannellum.css'];
    public $js = ['pannellum.js'];
}
