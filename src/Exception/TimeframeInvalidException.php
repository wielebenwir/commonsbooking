<?php

namespace CommonsBooking\Exception;

use CommonsBooking\Model\Booking;

class TimeframeInvalidException extends \Exception {

	public function __construct( string $message = '', int $code = 0, ?\Throwable $previous = null ) {
		// get immediate caller
		if ( debug_backtrace()[1]['args'][0] instanceof Booking ) {
			$message .= ' ' . __( 'Booking is saved as draft.', 'commonsbooking' );
		} else {
			$message .= ' ' . __( 'Timeframe is saved as draft.', 'commonsbooking' );
		}
		parent::__construct( $message, $code, $previous );
	}
}
