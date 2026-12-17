<?php
/**
 * @link https://cms.skeeks.com/
 * @copyright Copyright (c) 2010 SkeekS
 * @license https://cms.skeeks.com/license/
 */

namespace skeeks\cms\ceramic3d\sync;

/**
 * Картинки по адресу из API нет (HTTP 403/404): её пропускают, проект загружается без неё.
 */
class MediaMissingException extends \RuntimeException
{
}
