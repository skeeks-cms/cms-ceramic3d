<?php
/**
 * @link https://cms.skeeks.com/
 * @copyright Copyright (c) 2010 SkeekS
 * @license https://cms.skeeks.com/license/
 */

namespace skeeks\cms\ceramic3d\models;

use yii\behaviors\TimestampBehavior;
use yii\db\ActiveRecord;

/**
 * Проект галереи, удалённый с сайта вручную: синхронизация его не возвращает.
 *
 * @property int         $id
 * @property int         $cms_site_id
 * @property string      $gallery_id
 * @property string|null $number
 * @property string|null $name
 * @property int|null    $created_by
 * @property int|null    $created_at
 */
class Ceramic3dExcluded extends ActiveRecord
{
    public static function tableName()
    {
        return '{{%ceramic3d_excluded}}';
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
        return [
            ['class' => TimestampBehavior::class, 'updatedAtAttribute' => false],
        ];
    }

    /** Запомнить удалённый проект (повторный вызов ничего не меняет). */
    public static function remember(Ceramic3dProject $project, ?string $name = null): void
    {
        $exists = static::find()->andWhere(['cms_site_id' => $project->cms_site_id, 'gallery_id' => $project->gallery_id])->exists();
        if ($exists) {
            return;
        }
        $row = new static([
            'cms_site_id' => $project->cms_site_id,
            'gallery_id' => $project->gallery_id,
            'number' => $project->number,
            'name' => $name !== null ? mb_substr($name, 0, 255) : $project->source_name,
            'created_by' => (\Yii::$app->has('user', true) && \Yii::$app->user && !\Yii::$app->user->isGuest) ? (int)\Yii::$app->user->id : null,
        ]);
        $row->save(false);
    }
}
