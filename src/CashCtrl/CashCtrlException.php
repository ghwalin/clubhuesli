<?php

declare(strict_types=1);

namespace Clubhuesli\CashCtrl;

use RuntimeException;

/**
 * CashCtrl cannot be reached or refused a request. The message is German and shown to the user; it never
 * contains the API key.
 */
final class CashCtrlException extends RuntimeException
{
}
