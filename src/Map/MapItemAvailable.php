<?php

namespace CommonsBooking\Map;

use CommonsBooking\Helper\Wordpress;
use CommonsBooking\Model\Day;
use CommonsBooking\View\Calendar;
use DateInterval;
use DatePeriod;
use Exception;

class MapItemAvailable {

	/**
	 * Item is available
	 */
	const ITEM_AVAILABLE = 'available';


	/**
	 * Location closed because of holiday / official holiday
	 */
	const LOCATION_HOLIDAY = 'location-holiday';

	/**
	 * Item is partially booked
	 */
	const ITEM_PARTIALLY_BOOKED = 'partially-booked';

	/**
	 * Item is partially locked
	 */
	const ITEM_LOCKED = 'locked';


	/**
	 * Item is booked or blocked
	 */
	const ITEM_BOOKED = 'booked';

	/**
	 * No timeframe for item set
	 */
	const OUT_OF_TIMEFRAME = 'no-timeframe';

	/**
	 * Create availability data for items in the given locations.
	 *
	 * @param array<int, array<string, mixed>> $locations with postIDs as keys for an array with location data relevant for this map
	 * @param string                           $date_start
	 * @param string                           $date_end
	 *
	 * @return array <int, array<string, mixed>> postIDs of locations as keys for getCalendarDataArray data
	 * @throws Exception
	 */
	public static function create_items_availabilities( array $locations, string $date_start, string $date_end ): array {

		$startDay = new Day( $date_start );
		$endDay   = new Day( $date_end );

		$filter_period = new DatePeriod(
			Wordpress::getUTCDateTime( $date_start ),
			new DateInterval( 'P1D' ),
			Wordpress::getUTCDateTime( $date_end . ' +1 day' )
		);

		foreach ( $locations as $location_id => &$location ) {
			foreach ( $location['items'] as &$item ) {

				// Init availability array
				$availability = [];
				foreach ( $filter_period as $date ) {
					$availability[] = [
						'date'   => $date->format( 'Y-m-d' ),
						'status' => self::OUT_OF_TIMEFRAME,
					];
				}

				$calendarData = \CommonsBooking\Service\Calendar::getCalendarDataArray(
					$item['id'],
					$location_id,
					$startDay->getFormattedDate( 'Y-m-d' ),
					$endDay->getFormattedDate( 'Y-m-d' ),
				);

				// mark days in timeframe
				$availability = self::markDaysInTimeframe( $calendarData, $availability );

				$item['availability'] = $availability;
			}
		}

		return $locations;
	}

	/**
	 * This determines the status of the item based on the calendar data.
	 * For each day, the status is determined based on the following rules:
	 * - if there are no slots, the status is set to "locked"
	 * - if the day is a holiday, the status is set to "location-holiday"
	 * - if the day is locked and there are no slots, the status is set to "locked"
	 * - if the day is locked and the first and last slot are booked, the status is set to "booked"
	 * - if the day is locked and partially booked, the status is set to "partially-booked"
	 * - if neither of the above is true, the status is set to "available"
	 *
	 *  This logic should resemble the logic in the @see \CommonsBooking\Service\Calendar::processSlot() method because
	 *  otherwise days would be mapped differently throughout the plugin.
	 *
	 * @param array<string, mixed>                            $calendarData
	 * @param array<int, array{date: string, status: string}> $availabilities
	 *
	 * @return array<int, array{date: string, status: string}>
	 */
	protected static function markDaysInTimeframe( array $calendarData, array $availabilities ): array {
		// mark days which are inside a timeframe
		foreach ( $availabilities as &$availability ) {
			if ( array_key_exists( $availability['date'], $calendarData['days'] ) ) {
				$day = $calendarData['days'][ $availability['date'] ];
				if ( ! count( $day['slots'] ) ) {
					$availability['status'] = self::ITEM_LOCKED;
				} elseif ( $day['holiday'] ) {
					$availability['status'] = self::LOCATION_HOLIDAY;
				} elseif ( $day['locked'] && $day['firstSlotBooked'] && $day['lastSlotBooked'] ) {
					$availability['status'] = self::ITEM_BOOKED;
				} elseif ( $day['locked'] && $day['partiallyBookedDay'] ) {
					$availability['status'] = self::ITEM_PARTIALLY_BOOKED;
				} elseif ( $day['locked'] ) {
					$availability['status'] = self::ITEM_LOCKED;
				} else {
					$availability['status'] = self::ITEM_AVAILABLE;
				}
			}
		}

		return $availabilities;
	}
}
