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
use skeeks\cms\shop\models\ShopCmsContentElement;
use yii\base\Widget;

/**
 * «Плитка в проекте»: найденные на сайте товары проекта с ценой и кнопкой
 * «В корзину», ниже — материалы проекта, которых на сайте нет.
 *
 * Цена показывается по правилам магазина сайта (показ цен, только при наличии).
 * Итог «плитка для проекта от … ₽» считается только по товарам, которые
 * продаются штуками: количество Ceramic3D — штуки, а перевод в м² и упаковки
 * без размеров плитки был бы неверным.
 *
 * Шаблон: @skeeks/cms/ceramic3d/views/widgets/project-tiles.php (тема может перекрыть).
 */
class ProjectTilesWidget extends Widget
{
    /** @var Ceramic3dProject */
    public $project;

    public $viewFile = '@skeeks/cms/ceramic3d/views/widgets/project-tiles';

    /** Код единицы «штука» (ОКЕИ). */
    const MEASURE_PIECE = '796';

    public function run()
    {
        if (!$this->project) {
            return '';
        }
        ProjectAsset::register($this->view);

        $items = $this->project->getItems()->with(['productElement', 'shopProduct'])->all();
        $products = [];
        $others = [];
        $total = null;
        $shopSite = \Yii::$app->skeeks->site && method_exists(\Yii::$app->skeeks->site, 'getShopSite') ? \Yii::$app->skeeks->site->shopSite : null;
        foreach ($items as $item) {
            /** @var Ceramic3dProjectItem $item */
            $element = $item->productElement;
            if ($element instanceof ShopCmsContentElement && $element->active === 'Y' && $item->shopProduct) {
                $row = $this->productRow($item, $element, $shopSite);
                if ($row['money'] && $row['isPiece']) {
                    $line = clone $row['money'];
                    $line->mul((int)$item->quantity);
                    $total = $total ? $total->add($line) : $line;
                }
                $products[] = $row;
            } elseif ($item->isMaterial) {
                $others[] = $item;
            }
        }

        return $this->render($this->viewFile, [
            'project' => $this->project,
            'products' => $products,
            'others' => $others,
            'total' => $total,
        ]);
    }

    protected function productRow(Ceramic3dProjectItem $item, ShopCmsContentElement $element, $shopSite): array
    {
        $shopProduct = $item->shopProduct;
        $money = null;
        $show = $shopSite ? (bool)$shopSite->is_show_prices : true;
        if ($show && $shopSite && $shopSite->is_show_prices_only_quantity && !$shopSite->is_show_product_no_quantity && (float)$shopProduct->quantity <= 0) {
            $show = false;
        }
        if ($show && isset(\Yii::$app->shop)) {
            try {
                $helper = \Yii::$app->shop->cart->getProductPriceHelper($element);
                if ($helper && $helper->minMoney && (float)$helper->minMoney->amount > 0) {
                    $money = clone $helper->minMoney;
                }
            } catch (\Throwable $e) {
                $money = null;
            }
        }
        $measure = $shopProduct->measure;

        return [
            'item' => $item,
            'element' => $element,
            'shopProduct' => $shopProduct,
            'money' => $money,
            'measure' => $measure ? (string)($measure->symbol ?: $measure->name) : '',
            'isPiece' => (string)$shopProduct->measure_code === self::MEASURE_PIECE,
        ];
    }
}
