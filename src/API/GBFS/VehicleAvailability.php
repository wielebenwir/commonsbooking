<?php

namespace CommonsBooking\API\GBFS;

use CommonsBooking\API\AvailabilityRoute;
use CommonsBooking\Repository\Item;
use CommonsBooking\Repository\PostRepository;
use stdClass;
use WP_REST_Response;

class VehicleAvailability extends BaseRoute {

	/**
	 * The base of this controller's route.
	 *
	 * @var string
	 */
	protected $rest_base = 'vehicle_availability.json';

	/**
	 * Commons-API schema definition.
	 *
	 * @var string
	 */
	protected string $schemaUrl = COMMONSBOOKING_PLUGIN_DIR . 'includes/gbfs-json-schema/vehicle_availability.json';

	/**
	 * @param \CommonsBooking\Model\Item $item
	 * @param \WP_REST_Request           $request
	 *
	 * @return WP_REST_Response
	 * @throws \Exception
	 */
	public function prepare_item_for_response( $item, $request ): WP_REST_Response {
		$location = $item->getLocation();
		if ( ! $location ) {
			throw new \Exception( 'No location for item. (ID: ' . $item->ID . ')' );
		}

		$preparedItem                  = new stdClass();
		$preparedItem->vehicle_id      = strval( $item->getCloakedId() );
		$preparedItem->vehicle_type_id = VehicleTypes::DEFAULT_NAME;
		$preparedItem->station_id      = strval( $location->ID ); // This is what you could consider the home location. Regardless if the item is there atm or not.
		$preparedItem->availabilities  = self::getAvailabilities( $item );

		return new WP_REST_Response( $preparedItem );
	}

	/**
	 * @param \CommonsBooking\Model\Item $item
	 *
	 * @return array<int, stdClass>
	 */
	private static function getAvailabilities( \CommonsBooking\Model\Item $item ): array {
		$availabilities = AvailabilityRoute::getItemData( $item->ID );

		if ( empty( $availabilities ) ) {
			return [];
		}

		$firstAvailability = array_shift( $availabilities );
		$slots             = [
			(object) [
				'from' => $firstAvailability->start,
				'until' => $firstAvailability->end,
			],
		];

		foreach ( $availabilities as $availability ) {
			$gapSeconds = strtotime( $availability->start ) - strtotime( end( $slots )->until );

			if ( $gapSeconds < 59 ) {
				end( $slots )->until = $availability->end;
			} else {
				$slots[] = (object) [
					'from' => $availability->start,
					'until' => $availability->end,
				];
			}
		}

		return array_map(
			fn( $slot ) => (object) [
				'from' => self::formatSlotTime( $slot->from ),
				'until' => self::formatSlotTime( $slot->until ),
			],
			$slots
		);
	}

	protected static function getListName(): string {
		return 'vehicles';
	}


	protected static function getRepository(): PostRepository {
		// we iterate over posts with cb_item post type
		return new Item();
	}
}
