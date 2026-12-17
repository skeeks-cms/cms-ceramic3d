<?php
/**
 * @link https://cms.skeeks.com/
 * @copyright Copyright (c) 2010 SkeekS
 * @license https://cms.skeeks.com/license/
 */

namespace skeeks\cms\ceramic3d\widgets;

use skeeks\cms\ceramic3d\assets\ProjectAsset;
use skeeks\cms\ceramic3d\models\Ceramic3dProject;
use skeeks\cms\ceramic3d\models\Ceramic3dProjectItem;
use skeeks\cms\shop\models\ShopProduct;
use yii\base\Widget;

/**
 * «Эта плитка в проектах» для карточки товара или коллекции.
 *
 * Тема сайта ставит виджет сама (место блока в карточке зависит от темы):
 *   <?= \skeeks\cms\ceramic3d\widgets\ProductProjectsWidget::widget(['productIds' => [$model->id]]) ?>
 * Для товара с предложениями учитываются и его предложения. Пустой результат — пустая строка.
 *
 * Шаблон: @skeeks/cms/ceramic3d/views/widgets/product-projects.php (тема может перекрыть).
 */
class ProductProjectsWidget extends Widget
{
    /** @var int[] товары (shop_product.id) */
    public $productIds = [];

    /** @var int|null сколько проектов; по умолчанию — из настроек решения */
    public $limit;

    public $title = 'Эта плитка в готовых проектах';

    public $viewFile = '@skeeks/cms/ceramic3d/views/widgets/product-projects';

    public function run()
    {
        $ids = array_values(array_filter(array_map('intval', (array)$this->productIds)));
        if (!$ids || !\Yii::$app->skeeks->site) {
            return '';
        }
        $offerIds = ShopProduct::find()->select('id')->andWhere(['offers_pid' => $ids])->column();
        $ids = array_values(array_unique(array_merge($ids, array_map('intval', $offerIds))));
        $limit = $this->limit ?: (int)(\Yii::$app->ceramic3d->product_widget_limit ?: 4);

        $projects = Ceramic3dProject::find()->alias('p')
            ->innerJoin(['e' => '{{%cms_content_element}}'], 'e.id = p.id')
            ->andWhere(['p.cms_site_id' => (int)\Yii::$app->skeeks->site->id, 'e.active' => 'Y'])
            ->andWhere(['p.id' => Ceramic3dProjectItem::find()->select('ceramic3d_project_id')->andWhere(['shop_product_id' => $ids])])
            ->orderBy(['p.number' => SORT_DESC, 'p.id' => SORT_DESC])
            ->limit($limit)
            ->with('element')
            ->all();
        if (!$projects) {
            return '';
        }
        ProjectAsset::register($this->view);

        return $this->render($this->viewFile, ['projects' => $projects, 'title' => $this->title]);
    }
}
