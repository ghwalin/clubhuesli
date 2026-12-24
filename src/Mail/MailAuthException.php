<?php

declare(strict_types=1);

namespace Clubhuesli\Mail;

use RuntimeException;

/**
 * The login to the mail server failed (token, secret, password or configuration). It concerns every mail alike, so no
 * mail must lose an attempt because of it.
 */
final class MailAuthException extends RuntimeException
{
}
