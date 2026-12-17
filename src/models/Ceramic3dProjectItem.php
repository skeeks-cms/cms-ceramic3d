<?php
/**
 * @link https://cms.skeeks.com/
 * @copyright Copyright (c) 2010 SkeekS
 * @license https://cms.skeeks.com/license/
 */

namespace skeeks\cms\ceramic3d\models;

use skeeks\cms\shop\models\ShopCmsContentElement;
use skeeks\cms\shop\models\ShopProduct;
use yii\behaviors\TimestampBehavior;
use yii\db\ActiveRecord;

/**
 * Позиция состава проекта и найденный для неё товар сайта.
 *
 * @property int         $id
 * @property int         $ceramic3d_project_id
 * @property string      $source_item_id
 * @property int         $priority
 * @property string      $name
 * @property string      $vendor_code
 * @property string|null $manufacturer_name
 * @property string|null $collection_name
 * @property int         $quantity
 * @property float|null  $area
 * @property string|null $preview_url
 * @property int|null    $shop_product_id
 * @property string|null $match_method
 * @property int         $match_count
 *
 * @property Ceramic3dProject            $project
 * @property ShopProduct|null            $shopProduct
 * @property ShopCmsContentElement|null  $productElement
 */
class Ceramic3dProjectItem extends ActiveRecord
{
    const MATCH_SKU = 'sku';
    const MATCH_MANUAL = 'manual';

    public static function tableName()
    {
        return '{{%ceramic3d_project_item}}';
    }

    public function behaviors()
    {
        return [TimestampBehavior::class];
    }

    public function attributeLabels()
    {
        return [
            'name' => 'Название в Ceramic3D',
            'vendor_code' => 'Артикул',
            'manufacturer_name' => 'Производитель',
            'collection_name' => 'Коллекция',
            'quantity' => 'Количество',
            'shop_product_id' => 'Товар сайта',
            'match_method' => 'Привязка',
        ];
    }

    public function getProject()
    {
        return $this->hasOne(Ceramic3dProject::class, ['id' => 'ceramic3d_project_id']);
    }

    public function getShopProduct()
    {
        return $this->hasOne(ShopProduct::class, ['id' => 'shop_product_id']);
    }

    public function getProductElement()
    {
        return $this->hasOne(ShopCmsContentElement::class, ['id' => 'shop_product_id']);
    }

    /**
     * Позиция — отделочный материал производителя (плитка), а не мебель и
     * сантехника из библиотеки Ceramic3D (у них нет производителя и артикул
     * вида «$c3d…»).
     */
    public function getIsMaterial(): bool
    {
        return (string)$this->manufacturer_name !== '' && strpos((string)$this->vendor_code, '$c3d') !== 0;
    }

    public function getMatchText(): string
    {
        if ($this->match_method === self::MATCH_MANUAL) {
            return $this->shop_product_id ? 'вручную' : 'вручную: без товара';
        }
        if ($this->match_method === self::MATCH_SKU) {
            return $this->match_count > 1 ? 'по артикулу (найдено '.$this->match_count.')' : 'по артикулу';
        }

        return 'не найден';
    }
}
