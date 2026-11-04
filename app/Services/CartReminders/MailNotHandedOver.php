<?php

namespace App\Services\CartReminders;

use RuntimeException;

/**
 * The email could not be given to the mailer or the queue, and what was written
 * for it has been taken back. The cause has already been reported.
 */
class MailNotHandedOver extends RuntimeException {}
