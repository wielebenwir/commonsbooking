<?php

namespace CommonsBooking\Service;

use CommonsBooking\Exception\TimeframeInvalidException;

use Exception;

class BookingValidator {
	/**
	 * Will check if a backend booking is valid.
	 * Throws a TimeframeInvalidException containing the error message if the booking is not valid.
	 *
	 * @param \CommonsBooking\Model\Booking $booking
	 *
	 * @return true if booking is valid
	 * @throws TimeframeInvalidException
	 */
	public static function isValid( $booking ): bool {
		if ( $booking->getStartDate() > $booking->getEndDate() ) {
			throw new TimeframeInvalidException( 'Start date is after end date' );
		}

		try {
			$item = $booking->getItem();
			if ( ! $item ) {
				throw new Exception();
			}
		} catch ( Exception $e ) {
			throw new TimeframeInvalidException( __( 'Item not found', 'commonsbooking' ) );
		}

		try {
			$location = $booking->getLocation();
			if ( ! $location ) {
				throw new Exception();
			}
		} catch ( Exception $e ) {
			throw new TimeframeInvalidException( __( 'Location not found', 'commonsbooking' ) );
		}

		$timeframe = $booking->getBookableTimeFrame();
		if ( $timeframe === null ) {
			throw new TimeframeInvalidException( __( 'There is no timeframe for this booking. Please create a timeframe first.', 'commonsbooking' ) );
		}

		// validate if overlapping bookings exist
		$overlappingBookings = \CommonsBooking\Repository\Booking::getExistingBookings(
			$item->ID,
			$location->ID,
			$booking->getStartDate(),
			$booking->getEndDate(),
			$booking->ID
		);

		if ( count( $overlappingBookings ) >= 1 ) {
			foreach ( $overlappingBookings as $overlappingBooking ) {
				$overlappingBookingLinks[] = $overlappingBooking->getFormattedEditLink();
			}

			$formattedOverlappingLinks = implode( '<br>', $overlappingBookingLinks );

			throw new TimeframeInvalidException(
				__( 'There are one ore more overlapping bookings within the chosen timerange', 'commonsbooking' ) . PHP_EOL .
				__( 'Please adjust the start- or end-date.', 'commonsbooking' ) . PHP_EOL .
				// translators: %s list of urls to one or more booking pages
				sprintf( __( 'Affected Bookings: %s', 'commonsbooking' ), commonsbooking_sanitizeHTML( $formattedOverlappingLinks ) ),
			);
		}
		return true;
	}
}
