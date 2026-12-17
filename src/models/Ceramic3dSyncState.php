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
 * Курсор чтения изменений галереи сайта.
 *
 * @property int         $id
 * @property int         $cms_site_id
 * @property string|null $last_revision
 * @property string|null $key_fingerprint
 * @property int|null    $last_success_at
 */
class Ceramic3dSyncState extends ActiveRecord
{
    public static function tableName()
    {
        return '{{%ceramic3d_sync_state}}';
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

    /** Строка курсора сайта; создаётся при первом обращении. */
    public static function forSite(int $siteId): self
    {
        $state = static::findOne(['cms_site_id' => $siteId]);
        if ($state) {
            return $state;
        }
        try {
            $state = new static(['cms_site_id' => $siteId]);
            $state->save(false);
        } catch (\yii\db\IntegrityException $e) {
            $state = static::findOne(['cms_site_id' => $siteId]);
        }

        return $state;
    }

    /** Та же строка под блокировкой (внутри транзакции). */
    public static function lockForSite(int $siteId): self
    {
        $row = static::findBySql('SELECT * FROM '.static::tableName().' WHERE cms_site_id = :site FOR UPDATE', [':site' => $siteId])->one();
        if (!$row) {
            throw new \RuntimeException('Нет строки курсора сайта.');
        }

        return $row;
    }
}
