<?php
namespace Opencart\System\Library\Mail;
/**
 * Class TransportException
 *
 * A mail transport failure, distinct from invalid messages or application errors.
 * Diagnostics must not include credentials or raw server replies.
 */
class TransportException extends \Exception {}
