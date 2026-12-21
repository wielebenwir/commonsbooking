<?php

namespace CommonsBooking\Tests\Service;

use CommonsBooking\Service\TimeframeExport;
use CommonsBooking\Tests\Wordpress\CustomPostType_AJAX_Test;
use CommonsBooking\Tests\Wordpress\CustomPostTypeTest;

class TimeframeExport_AJAX_Test extends CustomPostType_AJAX_Test {

	protected $hooks              = [
		'cb_export_timeframes' => array(
			\CommonsBooking\Service\TimeframeExport::class,
			'ajaxExportCsv',
		),
	];
	protected $itemFieldKey       = 'item_meta_test';
	protected $itemFieldValue     = 'item_meta_test_value';
	protected $locationFieldKey   = 'location_meta_test';
	protected $locationFieldValue = 'location_meta_test_value';
	protected $userFieldKey       = 'user_meta_test';
	protected $userFieldValue     = 'user_meta_test_value';
	public function testAjaxExport_empty() {
		// first case: empty bookings
		$response = $this->runHook();
		$this->assertFalse( $response->success );
		$this->assertTrue( $response->error );
		$this->assertEquals( 'No data was found for the selected time period', $response->message );
	}

	public function testAjaxExport_twoBookings() {
		// create two bookings
		$firstBooking  = $this->createBooking(
			strtotime( CustomPostTypeTest::CURRENT_DATE ),
			strtotime( '+1 day', strtotime( CustomPostTypeTest::CURRENT_DATE ) )
		);
		$secondBooking = $this->createBooking(
			strtotime( '+2 days', strtotime( CustomPostTypeTest::CURRENT_DATE ) ),
			strtotime( '+3 days', strtotime( CustomPostTypeTest::CURRENT_DATE ) )
		);
		$response      = $this->runHook();
		$this->assertTrue( $response->success );
		$this->assertFalse( $response->error );
		$this->assertEquals( 'Export finished', $response->message );
		$stdObjects = TimeframeExportTest::csvStringToStdObjects( $response->csv );
		$this->assertEquals( 2, count( $stdObjects ) );
		$this->assertEqualsCanonicalizing(
			[ $firstBooking, $secondBooking ],
			array_map(
				function ( $stdObject ) {
					return $stdObject->ID;
				},
				$stdObjects
			)
		);
	}

	public function testAjaxExport_Paginated() {
		// create ITERATION_COUNT + 1 bookings so that we have to paginate
		$totalBookings = TimeframeExport::ITERATION_COUNTS + 1;
		for ( $i = 0; $i < $totalBookings; $i++ ) {
			$this->createBooking(
				strtotime( '+ ' . $i . ' days', strtotime( CustomPostTypeTest::CURRENT_DATE ) ),
				strtotime( '+ ' . ( $i + 1 ) . ' days', strtotime( CustomPostTypeTest::CURRENT_DATE ) )
			);
		}
		$firstPageResponse = $this->runHook();
		$this->assertFalse( $firstPageResponse->success );
		$this->assertFalse( $firstPageResponse->error );
		$this->assertEquals( 'Processed ' . TimeframeExport::ITERATION_COUNTS . ' of ' . $totalBookings . ' bookings', $firstPageResponse->progress );

		// let's set the $_POST data anew so that we can get the second page
		// we do the decoding and encoding to get an associative array from an object
		$_POST['data'] = json_decode( json_encode( $firstPageResponse ), true );
		// not sure if this is necessary, but let's set the nonce anew
		$_POST['_wpnonce']  = wp_create_nonce( 'cb_export_timeframes' );
		$secondPageResponse = $this->runHook();
		$this->assertTrue( $secondPageResponse->success );
		$this->assertFalse( $secondPageResponse->error );
		$this->assertEquals( 'Export finished', $secondPageResponse->message );
		$stdObjects = TimeframeExportTest::csvStringToStdObjects( $secondPageResponse->csv );
		$this->assertEquals( $totalBookings, count( $stdObjects ) );
		$this->assertEqualsCanonicalizing(
			$this->bookingIDs,
			array_map(
				function ( $stdObject ) {
					return $stdObject->ID;
				},
				$stdObjects
			)
		);
		// assert, that custom fields are still present
		foreach ( $stdObjects as $booking ) {
			$this->assertEquals( $this->itemFieldValue, $booking->{'item: ' . $this->itemFieldKey}, 'item metadata not present for booking with ID ' . $booking->ID );
			$this->assertEquals( $this->locationFieldValue, $booking->{'location: ' . $this->locationFieldKey}, 'location metadata not present for booking with ID ' . $booking->ID );
			$this->assertEquals( $this->userFieldValue, $booking->{'user: ' . $this->userFieldKey}, 'user metadata not present for booking with ID ' . $booking->ID );
		}
	}

	/**
	 * regression test for #2320
	 * @return void
	 */
	public function testAjaxExport_withCustomFields() {
		// create a booking
		$booking  = $this->createBooking(
			strtotime( CustomPostTypeTest::CURRENT_DATE ),
			strtotime( '+1 day', strtotime( CustomPostTypeTest::CURRENT_DATE ) )
		);
		$response = $this->runHook();
		$this->assertTrue( $response->success );
		$this->assertFalse( $response->error );
		$this->assertEquals( 'Export finished', $response->message );
		$stdObjects = TimeframeExportTest::csvStringToStdObjects( $response->csv );
		$this->assertEquals( 1, count( $stdObjects ) );
		$exportedBooking = reset( $stdObjects );
		$this->assertEquals( $this->itemFieldValue, $exportedBooking->{'item: ' . $this->itemFieldKey} );
		$this->assertEquals( $this->locationFieldValue, $exportedBooking->{'location: ' . $this->locationFieldKey} );
		$this->assertEquals( $this->userFieldValue, $exportedBooking->{'user: ' . $this->userFieldKey} );
	}

	/**
	 * Regression test: with the d/m/Y date format, 13/07/2021 was rejected as "Invalid end date".
	 */
	public function testAjaxExport_dayFirstDateFormat() {
		add_filter( 'locale', fn() => 'fr_FR' );
		update_option( 'date_format', 'd/m/Y' );
		$inRange = $this->createBooking( strtotime( '2021-07-05' ), strtotime( '2021-07-06' ) );
		$this->createBooking( strtotime( '2021-09-01' ), strtotime( '2021-09-02' ) );
		$_POST['data']['settings']['exportStartDate'] = '01/07/2021';
		$_POST['data']['settings']['exportEndDate']   = '13/07/2021';

		$response = $this->runHook();

		$this->assertTrue( $response->success, $response->message ?? '' );
		$this->assertEquals( [ $inRange ], array_column( TimeframeExportTest::csvStringToStdObjects( $response->csv ), 'ID' ) );
	}

	/**
	 * Only the first request has the dates in the datepicker format, the next pages get them as Y-m-d.
	 */
	public function testAjaxExport_PaginatedDayFirstDateFormat() {
		update_option( 'date_format', 'd/m/Y' );
		$inRange = [];
		for ( $i = 0; $i <= TimeframeExport::ITERATION_COUNTS; $i++ ) {
			$inRange[] = $this->createBooking( strtotime( '2021-07-05' ), strtotime( '2021-07-06' ) );
		}
		$this->createBooking( strtotime( '2021-09-01' ), strtotime( '2021-09-02' ) );
		$_POST['data']['settings']['exportStartDate'] = '01/07/2021';
		$_POST['data']['settings']['exportEndDate']   = '13/07/2021';

		$firstPageResponse = $this->runHook();
		$this->assertFalse( $firstPageResponse->error, $firstPageResponse->message ?? '' );
		$this->assertSame( '2021-07-01', $firstPageResponse->settings->exportStartDate );
		$this->assertSame( '2021-07-13', $firstPageResponse->settings->exportEndDate );

		$_POST['data']      = json_decode( json_encode( $firstPageResponse ), true );
		$secondPageResponse = $this->runHook();
		$this->assertTrue( $secondPageResponse->success, $secondPageResponse->message ?? '' );
		$this->assertEqualsCanonicalizing( $inRange, array_column( TimeframeExportTest::csvStringToStdObjects( $secondPageResponse->csv ), 'ID' ) );
	}

	public function set_up() {
		parent::set_up();
		update_post_meta( $this->itemID, $this->itemFieldKey, $this->itemFieldValue );
		update_post_meta( $this->locationID, $this->locationFieldKey, $this->locationFieldValue );
		update_user_meta( $this->userID, $this->userFieldKey, $this->userFieldValue );
		$currentDateNextMonth = new \DateTime( CustomPostTypeTest::CURRENT_DATE );
		$currentDateNextMonth->modify( '+2 years' );
		$currentDateNextMonth = $currentDateNextMonth->format( 'd.m.Y' );
		$exportSettings       = array(
			'exportType'      => 'all',
			'exportStartDate' => CustomPostTypeTest::CURRENT_DATE,
			'exportEndDate'   => $currentDateNextMonth,
			'locationFields'  => $this->locationFieldKey,
			'itemFields'      => $this->itemFieldKey,
			'userFields'      => $this->userFieldKey,
		);
		$progressText         = '0/0 bookings exported';
		$_POST['data']        = [
			'settings' => $exportSettings,
			'progress' => $progressText,
		];
	}
}
