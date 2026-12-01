<?php
/**
 * Temporary failure exception.
 *
 * @package DeltaMove
 */

defined( 'ABSPATH' ) || exit;

/**
 * A failure that may go away if the same request is tried again, such as a
 * dropped connection or a server timeout.
 */
class DeltaMove_Retry_Exception extends DeltaMove_Exception {
}
