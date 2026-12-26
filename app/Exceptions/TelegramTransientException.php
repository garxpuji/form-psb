<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/**
 * Telegram could not be reached or is temporarily refusing requests, so sending again later can succeed.
 */
class TelegramTransientException extends RuntimeException {}
