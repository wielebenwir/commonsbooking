<?php

namespace CommonsBooking\Tests\Wordpress\CustomPostType;

use CommonsBooking\Tests\Wordpress\CustomPostTypeTest;
use CommonsBooking\Wordpress\CustomPostType\Booking;
use SlopeIt\ClockMock\ClockMock;

/**
 * Tests the actions `commonsbooking_booking_confirmed` and `commonsbooking_booking_canceled`
 * on the routes a booking can take. Each entry in $fired is [ action, booking id, old status ].
 */
class BookingStatusTransitionTest extends CustomPostTypeTest {

	/** @var array<int, array{0: string, 1: int, 2: string}> */
	private array $fired = [];

	private \Closure $listener;

	/**
	 * Route 1: a user books in the frontend: unconfirmed, then confirmed, then canceled.
	 */
	public function testFrontendRoute() {
		$date = new \DateTime( self::CURRENT_DATE );
		$date->modify( '-1 day' );
		ClockMock::freeze( $date );

		$bookingId = $this->request( 'unconfirmed' );
		$this->assertSame( [], $this->fired, 'unconfirmed is not announced' );

		$this->request( 'confirmed', $bookingId );
		$this->request( 'canceled', $bookingId );

		// the cancellation also runs Booking::cancel(), which must not announce it a second time
		$this->assertSame(
			[
				[ 'commonsbooking_booking_confirmed', $bookingId, 'unconfirmed' ],
				[ 'commonsbooking_booking_canceled', $bookingId, 'confirmed' ],
			],
			$this->fired
		);
	}

	/**
	 * Route 2: a booking is inserted by code as confirmed (e.g. the CB1 migration), it has no previous status.
	 */
	public function testImportRoute() {
		$bookingId          = wp_insert_post(
			[
				'post_type'   => Booking::$postType,
				'post_status' => 'confirmed',
				'post_title'  => 'Booking',
			]
		);
		$this->bookingIds[] = $bookingId;

		$this->assertSame( [ [ 'commonsbooking_booking_confirmed', $bookingId, 'new' ] ], $this->fired );
	}

	/**
	 * Route 3: Booking::cancel() writes the status with SQL (restrictions, personal data eraser).
	 */
	public function testCancelMethodRoute() {
		$date = new \DateTime( self::CURRENT_DATE );
		$date->modify( '-1 day' );
		ClockMock::freeze( $date );

		$bookingId = $this->request( 'unconfirmed' );
		$this->request( 'confirmed', $bookingId );
		$this->fired = [];

		$booking = new \CommonsBooking\Model\Booking( $bookingId );
		$booking->cancel();
		$booking->cancel(); // the object still holds the old status, must not announce again

		$this->assertSame( [ [ 'commonsbooking_booking_canceled', $bookingId, 'confirmed' ] ], $this->fired );
	}

	/**
	 * Sends a frontend booking request for the bookable day and returns the booking id.
	 *
	 * @param string   $status    the requested post status
	 * @param int|null $bookingId id of the existing booking, null for a new one
	 */
	private function request( string $status, ?int $bookingId = null ): int {
		$id                 = Booking::handleBookingRequest(
			$this->itemId,
			$this->locationId,
			$status,
			$bookingId,
			null,
			strtotime( self::CURRENT_DATE ),
			strtotime( '+1 day', strtotime( self::CURRENT_DATE ) ),
			$bookingId ? get_post( $bookingId )->post_name : null,
			null
		);
		$this->bookingIds[] = $id;
		return $id;
	}

	protected function setUp(): void {
		parent::setUp();
		$this->createBookableTimeFrameIncludingCurrentDay();
		$this->createSubscriber();
		wp_set_current_user( $this->subscriberId );

		$this->fired    = [];
		$this->listener = function ( \CommonsBooking\Model\Booking $booking, string $oldStatus ) {
			$this->fired[] = [ current_action(), $booking->ID, $oldStatus ];
		};
		// the plugin registers this already, adding the same callback again changes nothing
		add_action( 'transition_post_status', [ Booking::class, 'transitionPostStatus' ], 10, 3 );
		add_action( 'commonsbooking_booking_confirmed', $this->listener, 10, 2 );
		add_action( 'commonsbooking_booking_canceled', $this->listener, 10, 2 );
	}

	protected function tearDown(): void {
		remove_action( 'commonsbooking_booking_confirmed', $this->listener );
		remove_action( 'commonsbooking_booking_canceled', $this->listener );
		parent::tearDown();
	}
}
