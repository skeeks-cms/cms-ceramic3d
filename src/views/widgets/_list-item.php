<?php
/**
 * Элемент ListView раздела «Готовые проекты»: та же карточка, что в блоках.
 *
 * @var $this \yii\web\View
 * @var $model \skeeks\cms\ceramic3d\models\Ceramic3dProject
 */
echo $this->render('@skeeks/cms/ceramic3d/views/widgets/_card', ['project' => $model]);
