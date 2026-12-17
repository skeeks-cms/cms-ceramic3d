<?php
/**
 * @link https://cms.skeeks.com/
 * @copyright Copyright (c) 2010 SkeekS
 * @license https://cms.skeeks.com/license/
 */

namespace skeeks\cms\ceramic3d\models;

use skeeks\cms\models\CmsContentElement;
use skeeks\cms\shop\models\ShopCmsContentElement;
use yii\behaviors\TimestampBehavior;
use yii\db\ActiveRecord;

/**
 * Готовый проект: расширение элемента контента с тем же id (по образцу shop_product).
 *
 * @property int         $id
 * @property int         $cms_site_id
 * @property string      $gallery_id
 * @property string      $project_id
 * @property string|null $number
 * @property string      $status
 * @property int         $is_exportable
 * @property string|null $revision
 * @property string|null $room_type
 * @property string|null $room_type_name
 * @property string|null $source_name
 * @property int         $is_hidden
 * @property int         $items_total
 * @property int         $items_matched
 * @property int|null    $synced_at
 * @property int|null    $created_at
 * @property int|null    $updated_at
 *
 * @property CmsContentElement          $element
 * @property Ceramic3dProjectMedia[]    $media
 * @property Ceramic3dProjectMedia[]    $panos
 * @property Ceramic3dProjectItem[]     $items
 */
class Ceramic3dProject extends ActiveRecord
{
    const STATUS_PENDING = 'pending';
    const STATUS_PUBLISHED = 'published';
    const STATUS_HIDDEN = 'hidden';

    public static function tableName()
    {
        return '{{%ceramic3d_project}}';
    }

    /**
     * Запрос со штатным отбором по сайту: BackendModelController находит запись
     * через ->cmsSite(), если у модели есть cms_site_id.
     */
    public static function find()
    {
        return new \skeeks\cms\query\CmsActiveQuery(get_called_class());
    }

    public function behaviors()
    {
        return [TimestampBehavior::class];
    }

    public function rules()
    {
        return [
            [['is_hidden'], 'boolean'],
        ];
    }

    public function attributeLabels()
    {
        return [
            'id' => 'ID',
            'number' => 'Номер',
            'status' => 'Статус в Ceramic3D',
            'room_type_name' => 'Помещение',
            'is_hidden' => 'Скрыт вручную',
            'items_total' => 'Позиций',
            'items_matched' => 'Найдено на сайте',
            'synced_at' => 'Обновлён',
        ];
    }

    public static function statuses(): array
    {
        return [
            self::STATUS_PUBLISHED => 'Опубликован',
            self::STATUS_PENDING => 'Не опубликован',
            self::STATUS_HIDDEN => 'Скрыт в Ceramic3D',
        ];
    }

    public function getStatusText(): string
    {
        return self::statuses()[$this->status] ?? (string)$this->status;
    }

    public function getElement()
    {
        return $this->hasOne(ShopCmsContentElement::class, ['id' => 'id']);
    }

    public function getMedia()
    {
        return $this->hasMany(Ceramic3dProjectMedia::class, ['ceramic3d_project_id' => 'id'])
            ->orderBy(['kind' => SORT_ASC, 'priority' => SORT_ASC, 'id' => SORT_ASC]);
    }

    public function getPanos()
    {
        return $this->hasMany(Ceramic3dProjectMedia::class, ['ceramic3d_project_id' => 'id'])
            ->andWhere(['kind' => Ceramic3dProjectMedia::KIND_PANO])
            ->orderBy(['priority' => SORT_ASC, 'id' => SORT_ASC]);
    }

    public function getItems()
    {
        return $this->hasMany(Ceramic3dProjectItem::class, ['ceramic3d_project_id' => 'id'])
            ->orderBy(['priority' => SORT_ASC, 'id' => SORT_ASC]);
    }

    /**
     * Проект удаляется вместе со своим элементом контента: удаление элемента
     * снимает и эту строку (внешний ключ), а Bootstrap запоминает проект
     * в исключённых, чтобы синхронизация его не вернула.
     */
    public function delete()
    {
        $element = $this->element;
        if ($element) {
            return $element->delete() !== false ? 1 : false;
        }

        return parent::delete();
    }

    /** Ручное скрытие (дубль и т.п.) сразу меняет показ элемента. */
    public function afterSave($insert, $changedAttributes)
    {
        parent::afterSave($insert, $changedAttributes);
        if (!$insert && array_key_exists('is_hidden', $changedAttributes) && (int)$changedAttributes['is_hidden'] !== (int)$this->is_hidden) {
            CmsContentElement::updateAll(['active' => $this->getShouldBeActive() ? 'Y' : 'N'], ['id' => (int)$this->id]);
        }
    }

    /** Показывать ли проект на сайте по его статусу и ручному скрытию. */
    public function getShouldBeActive(): bool
    {
        if ($this->is_hidden) {
            return false;
        }
        if ($this->status === self::STATUS_PUBLISHED) {
            return true;
        }
        $site = \skeeks\cms\models\CmsSite::findOne((int)$this->cms_site_id);

        return $this->is_exportable && $site && \Yii::$app->ceramic3d->forSite($site)->is_import_exportable;
    }

    /** Название проекта для людей: «№ 00100 · Альма и Примавера». */
    public function getTitle(): string
    {
        $name = $this->element ? (string)$this->element->name : (string)$this->source_name;

        return trim(($this->number ? '№ '.$this->number.' · ' : '').$name, ' ·');
    }
}
