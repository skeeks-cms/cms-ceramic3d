<?php
/**
 * @link https://cms.skeeks.com/
 * @copyright Copyright (c) 2010 SkeekS
 * @license https://cms.skeeks.com/license/
 */

namespace skeeks\cms\ceramic3d\assets;

use yii\web\AssetBundle;

/**
 * Оформление списка и карточек проектов. Цвета и скругления — CSS-переменные
 * `--c3d-*`: тема сайта задаёт их, не копируя стили.
 */
class ProjectAsset extends AssetBundle
{
    public $sourcePath = '@skeeks/cms/ceramic3d/assets/src';
    public $css = ['ceramic3d.css'];
}
