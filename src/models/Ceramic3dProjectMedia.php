<?php
/**
 * @link https://cms.skeeks.com/
 * @copyright Copyright (c) 2010 SkeekS
 * @license https://cms.skeeks.com/license/
 */

namespace skeeks\cms\ceramic3d\models;

use skeeks\cms\models\CmsStorageFile;
use yii\behaviors\TimestampBehavior;
use yii\db\ActiveRecord;

/**
 * Картинка проекта, скопированная в хранилище сайта: обложка, рендер или панорама.
 *
 * Обложка и рендеры принадлежат элементу (image_id, imageIds): при их замене
 * CMS сама удаляет прежний файл. Файлы панорам принадлежат пакету: их
 * удаляет синхронизация, когда панорама пропала из проекта.
 *
 * @property int         $id
 * @property int         $ceramic3d_project_id
 * @property string      $kind
 * @property int         $priority
 * @property string      $source_url
 * @property string      $source_hash
 * @property string|null $source_etag
 * @property int|null    $storage_file_id
 * @property float|null  $pitch
 * @property float|null  $yaw
 *
 * @property CmsStorageFile|null $storageFile
 */
class Ceramic3dProjectMedia extends ActiveRecord
{
    const KIND_COVER = 'cover';
    const KIND_PHOTO = 'photo';
    const KIND_PANO = 'pano';

    public static function tableName()
    {
        return '{{%ceramic3d_project_media}}';
    }

    public function behaviors()
    {
        return [TimestampBehavior::class];
    }

    public function getStorageFile()
    {
        return $this->hasOne(CmsStorageFile::class, ['id' => 'storage_file_id']);
    }

    public static function hashUrl(string $url): string
    {
        return sha1($url);
    }
}
