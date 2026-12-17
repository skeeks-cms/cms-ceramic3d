<?php
/**
 * @link https://cms.skeeks.com/
 * @copyright Copyright (c) 2010 SkeekS
 * @license https://cms.skeeks.com/license/
 */

namespace skeeks\cms\ceramic3d\client;

/**
 * Ошибка API Ceramic3D. Текст никогда не содержит ключа.
 */
class GalleryApiException extends \RuntimeException
{
    /** @var bool сбой временный: задание стоит повторить позже */
    public $isTemporary = false;

    public function __construct($message = '', $code = 0, ?\Throwable $previous = null, bool $isTemporary = false)
    {
        parent::__construct($message, (int)$code, $previous);
        $this->isTemporary = $isTemporary;
    }
}
