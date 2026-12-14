<?php

namespace CommonsBooking\Tests\Wordpress\CustomPostType;

use CommonsBooking\Wordpress\CustomPostType\Item;
use CommonsBooking\Wordpress\CustomPostType\Location;
use CommonsBooking\Wordpress\CustomPostType\Timeframe;
use CommonsBooking\Tests\Wordpress\CustomPostTypeTest;


class TimeframeTest extends CustomPostTypeTest {

	public $testPostId;

	public function testGetItemSelectionString() {
		$item      = \CommonsBooking\Repository\Item::getPostById( $this->itemId );
		$timeframe = \CommonsBooking\Repository\Timeframe::getPostById( $this->createBookableTimeFrameIncludingCurrentDay() );
		$this->assertEquals( $item->post_title, Timeframe::getItemSelectionString( $timeframe ) );
		$this->createItem( 'Second Item', 'publish' );
		$allHoliday = new \CommonsBooking\Model\Timeframe( $this->createHolidayTimeframeForAllItemsAndLocations() );
		$this->assertEquals( 'All', Timeframe::getItemSelectionString( $allHoliday ) );
		// update postmeta to seem like a manual selection of all items
		update_post_meta( $allHoliday->ID, \CommonsBooking\Model\Timeframe::META_ITEM_SELECTION_TYPE, \CommonsBooking\Model\Timeframe::SELECTION_MANUAL_ID );
		$this->assertEquals( 'Multiple', Timeframe::getItemSelectionString( $allHoliday ) );
		// update postmeta to seem like category selection
		update_post_meta( $allHoliday->ID, \CommonsBooking\Model\Timeframe::META_ITEM_SELECTION_TYPE, \CommonsBooking\Model\Timeframe::SELECTION_CATEGORY_ID );
		$this->assertEquals( 'Multiple (by category)', Timeframe::getItemSelectionString( $allHoliday ) );
		// manual selection of exactly one item shows its title
		update_post_meta( $allHoliday->ID, \CommonsBooking\Model\Timeframe::META_ITEM_SELECTION_TYPE, \CommonsBooking\Model\Timeframe::SELECTION_MANUAL_ID );
		update_post_meta( $allHoliday->ID, \CommonsBooking\Model\Timeframe::META_ITEM_ID_LIST, [ $this->itemId ] );
		$this->assertEquals( $item->post_title, Timeframe::getItemSelectionString( $allHoliday ) );
		// nothing selected
		delete_post_meta( $allHoliday->ID, \CommonsBooking\Model\Timeframe::META_ITEM_ID_LIST );
		delete_post_meta( $allHoliday->ID, \CommonsBooking\Model\Timeframe::META_ITEM_ID );
		$this->assertEquals( '-', Timeframe::getItemSelectionString( $allHoliday ) );
	}

	public function testGetLocationSelectionString() {
		$location  = \CommonsBooking\Repository\Location::getPostById( $this->locationId );
		$timeframe = \CommonsBooking\Repository\Timeframe::getPostById( $this->createBookableTimeFrameIncludingCurrentDay() );
		$this->assertEquals( $location->post_title, Timeframe::getLocationSelectionString( $timeframe ) );
		$this->createLocation( 'Second Location', 'publish' );
		$allHoliday = new \CommonsBooking\Model\Timeframe( $this->createHolidayTimeframeForAllItemsAndLocations() );
		$this->assertEquals( 'All', Timeframe::getLocationSelectionString( $allHoliday ) );
		// update postmeta to seem like a manual selection of all locations
		update_post_meta( $allHoliday->ID, \CommonsBooking\Model\Timeframe::META_LOCATION_SELECTION_TYPE, \CommonsBooking\Model\Timeframe::SELECTION_MANUAL_ID );
		$this->assertEquals( 'Multiple', Timeframe::getLocationSelectionString( $allHoliday ) );
		// update postmeta to seem like category selection
		update_post_meta( $allHoliday->ID, \CommonsBooking\Model\Timeframe::META_LOCATION_SELECTION_TYPE, \CommonsBooking\Model\Timeframe::SELECTION_CATEGORY_ID );
		$this->assertEquals( 'Multiple (by category)', Timeframe::getLocationSelectionString( $allHoliday ) );
		// manual selection of exactly one location shows its title
		update_post_meta( $allHoliday->ID, \CommonsBooking\Model\Timeframe::META_LOCATION_SELECTION_TYPE, \CommonsBooking\Model\Timeframe::SELECTION_MANUAL_ID );
		update_post_meta( $allHoliday->ID, \CommonsBooking\Model\Timeframe::META_LOCATION_ID_LIST, [ $this->locationId ] );
		$this->assertEquals( $location->post_title, Timeframe::getLocationSelectionString( $allHoliday ) );
		// nothing selected
		delete_post_meta( $allHoliday->ID, \CommonsBooking\Model\Timeframe::META_LOCATION_ID_LIST );
		delete_post_meta( $allHoliday->ID, \CommonsBooking\Model\Timeframe::META_LOCATION_ID );
		$this->assertEquals( '-', Timeframe::getLocationSelectionString( $allHoliday ) );
	}

	protected function setUp(): void {
		parent::setUp();

		$this->testPostId = wp_insert_post(
			[
				'post_title'   => 'Booking',
			]
		);

		// Timeframe is a booking
		update_post_meta( $this->testPostId, 'type', Timeframe::BOOKING_ID );
	}

	protected function tearDown(): void {
		parent::tearDown();
	}

	public function testIsLocked() {
		$timeframe = get_post( $this->testPostId );
		$this->assertTrue( Timeframe::isLocked( $timeframe ) );
	}

	public function testIsOverBookable() {
		$timeframe = get_post( $this->testPostId );
		$this->assertFalse( Timeframe::isOverBookable( $timeframe ) );
	}

	public function testGetTimeframeRepetitions() {
		$this->assertIsArray( Timeframe::getTimeFrameRepetitions() );
	}

	public function testGetSelectionOptions() {
		$this->createCBManager();
		$this->createAdministrator();
		wp_set_current_user( $this->adminUserID );
		$this->assertCount( 3, Timeframe::getSelectionOptions() );
		wp_set_current_user( $this->cbManagerUserID );
		$this->assertCount( 1, Timeframe::getSelectionOptions() );
	}

	public function testGetGridOptions() {
		$this->assertIsArray( Timeframe::getGridOptions() );
	}

	/**
	 * Tests that the save post function validates the timeframe and saves it as draft if it is invalid.
	 * Also tests, that the timeframes with manual repetition are assigned a valid REPETITION_START and REPETITION_END dynamically.
	 * @return void
	 */
	public function testPostSaving() {
		$validDailyTimeframe = $this->createTimeframe(
			$this->locationId,
			$this->itemId,
			strtotime( '+1 day', strtotime( self::CURRENT_DATE ) ),
			strtotime( '+10 days', strtotime( self::CURRENT_DATE ) ),
			Timeframe::BOOKABLE_ID,
			'on',
			'd'
		);
		$timeframeCPT        = new Timeframe();
		$timeframeCPT->savePost( $validDailyTimeframe, get_post( $validDailyTimeframe ) );

		$this->assertEquals( 'publish', get_post_status( $validDailyTimeframe ) );

		$invalidDailyTimeframe = $this->createTimeframe(
			null,
			$this->itemId,
			strtotime( self::CURRENT_DATE ),
			strtotime( '-10 days', strtotime( self::CURRENT_DATE ) ),
			Timeframe::BOOKABLE_ID,
			'on',
			'd'
		);
		$timeframeCPT->savePost( $invalidDailyTimeframe, get_post( $invalidDailyTimeframe ) );
		$this->assertEquals( 'draft', get_post_status( $invalidDailyTimeframe ) );

		$manualRepetitionTimeframe = $this->createTimeframe(
			$this->locationId,
			$this->itemId,
			null,
			null,
			Timeframe::BOOKABLE_ID,
			'on',
			'manual',
			0,
			'08:00 AM',
			'12:00 PM',
			'publish',
			[ '1', '2', '3', '4', '5', '6', '7' ],
			"{$this->dateFormatted}"
		);
		$timeframeCPT->savePost( $manualRepetitionTimeframe, get_post( $manualRepetitionTimeframe ) );
		$this->assertEquals( 'publish', get_post_status( $manualRepetitionTimeframe ) );
		$this->assertEquals( strtotime( self::CURRENT_DATE ), get_post_meta( $manualRepetitionTimeframe, \CommonsBooking\Model\Timeframe::REPETITION_START, true ) );
		// the end date is always moved to the last second of the day
		$this->assertEquals( strtotime( '+23 Hours +59 Minutes +59 Seconds', strtotime( self::CURRENT_DATE ) ), get_post_meta( $manualRepetitionTimeframe, \CommonsBooking\Model\Timeframe::REPETITION_END, true ) );
	}

	public function testManageTimeframeMeta_withItemTaxonomy() {
		// First, let's test if we can assign a timeframe to all items
		$timeframeId = $this->createBookableTimeFrameIncludingCurrentDay();
		// We now create a second item that can be automatically assigned with the "ALL" option
		$secondItemId = $this->createItem( 'Second Item' );
		// now, let's set our timeframe to be assigned to all items
		update_post_meta(
			$timeframeId,
			\CommonsBooking\Model\Timeframe::META_ITEM_SELECTION_TYPE,
			\CommonsBooking\Model\Timeframe::SELECTION_ALL_ID
		);
		// and run our function to update the information
		\CommonsBooking\Wordpress\CustomPostType\Timeframe::manageTimeframeMeta( $timeframeId );
		// now, let's check if our second item is assigned to our timeframe by getting the timeframe with the specific second item
		$timeframe = \CommonsBooking\Repository\Timeframe::get(
			[ $this->locationId ],
			[ $secondItemId ],
		);
		$this->assertEquals( 1, count( $timeframe ) );
		$this->assertEquals( $timeframeId, $timeframe[0]->ID );

		\CommonsBooking\Wordpress\CustomPostType\Item::registerPostTypeTaxonomy();

		// Let's assign our item to a category, that timeframe also to the same category and check if we can still get the timeframe
		$term = wp_create_term( 'Test Category', Item::getTaxonomyName() );
		wp_set_post_terms( $secondItemId, [ $term['term_id'] ], Item::getTaxonomyName() );
		// check, if our item is assigned to the category
		$terms = wp_get_post_terms( $secondItemId, Item::getTaxonomyName() );
		$this->assertEquals( 1, count( $terms ) );
		$this->assertEquals( $term['term_id'], $terms[0]->term_id );

		// now, let's assign our timeframe meta to the same category, we clear the multi select
		update_post_meta(
			$timeframeId,
			\CommonsBooking\Model\Timeframe::META_ITEM_ID_LIST,
			[]
		);
		update_post_meta(
			$timeframeId,
			\CommonsBooking\Model\Timeframe::META_ITEM_SELECTION_TYPE,
			\CommonsBooking\Model\Timeframe::SELECTION_CATEGORY_ID
		);
		update_post_meta(
			$timeframeId,
			\CommonsBooking\Model\Timeframe::META_ITEM_CATEGORY_IDS,
			( [ strval( $term['term_id'] ) ] )
		);
		// and run our function to update the information
		\CommonsBooking\Wordpress\CustomPostType\Timeframe::manageTimeframeMeta( $timeframeId );
		// now, let's check if our second item is assigned to our timeframe by getting the timeframe with the specific second item
		$timeframe = \CommonsBooking\Repository\Timeframe::get(
			[ $this->locationId ],
			[ $secondItemId ],
		);
		$this->assertEquals( 1, count( $timeframe ) );
		$this->assertEquals( $timeframeId, $timeframe[0]->ID );
	}

	public function testManageTimeframeMeta_withLocationTaxonomy() {

		// First, let's test if we can assign a timeframe to all items
		$timeframeId = $this->createBookableTimeFrameIncludingCurrentDay();
		// We now create a second location that can be automatically assigned with the "ALL" option
		$secondLocationId = $this->createLocation( 'Second Location' );
		// now, let's set our timeframe to be assigned to all locations
		update_post_meta(
			$timeframeId,
			\CommonsBooking\Model\Timeframe::META_LOCATION_SELECTION_TYPE,
			\CommonsBooking\Model\Timeframe::SELECTION_ALL_ID
		);
		// and run our function to update the information
		\CommonsBooking\Wordpress\CustomPostType\Timeframe::manageTimeframeMeta( $timeframeId );
		// now, let's check if our second location is assigned to our timeframe by getting the timeframe with the
		// specific second location
		$timeframe = \CommonsBooking\Repository\Timeframe::get(
			[ $secondLocationId ],
			[ $this->itemId ],
		);
		$this->assertEquals( 1, count( $timeframe ) );
		$this->assertEquals( $timeframeId, $timeframe[0]->ID );

		\CommonsBooking\Wordpress\CustomPostType\Location::registerPostTypeTaxonomy();

		// Let's assign our location to a category, that timeframe also to the same category and check if we can
		// still get the timeframe
		$term = wp_create_term( 'Location Test Category', Location::getTaxonomyName() );
		wp_set_post_terms( $secondLocationId, [ $term['term_id'] ], Location::getTaxonomyName() );
		// check, if our location is assigned to the category
		$terms = wp_get_post_terms( $secondLocationId, Location::getTaxonomyName() );
		$this->assertEquals( 1, count( $terms ) );
		$this->assertEquals( $term['term_id'], $terms[0]->term_id );

		// now, let's assign our timeframe meta to the same category, we clear the multi select
		update_post_meta(
			$timeframeId,
			\CommonsBooking\Model\Timeframe::META_LOCATION_ID_LIST,
			[]
		);
		update_post_meta(
			$timeframeId,
			\CommonsBooking\Model\Timeframe::META_LOCATION_SELECTION_TYPE,
			\CommonsBooking\Model\Timeframe::SELECTION_CATEGORY_ID
		);
		update_post_meta(
			$timeframeId,
			\CommonsBooking\Model\Timeframe::META_LOCATION_CATEGORY_IDS,
			( [ strval( $term['term_id'] ) ] )
		);
		// and run our function to update the information
		\CommonsBooking\Wordpress\CustomPostType\Timeframe::manageTimeframeMeta( $timeframeId );
		// now, let's check if our second location is assigned to our timeframe by getting the timeframe
		// with the specific location
		$timeframe = \CommonsBooking\Repository\Timeframe::get(
			[ $secondLocationId ],
			[ $this->itemId ],
		);
		$this->assertEquals( 1, count( $timeframe ) );
		$this->assertEquals( $timeframeId, $timeframe[0]->ID );
	}

	/**
	 * This test just checks for the functionality of removing the multi-select option item-id-list and location-id-list
	 * for Timeframes that are NOT Holidays (not yet supported #507)
	 *
	 * The other part is tested in
	 * @see \CommonsBooking\Tests\Service\UpgradeTest::testRemoveBreakingPostmeta()
	 * @return void
	 */
	public function testRemoveIrrelevantPostmeta() {
		$tf = new \CommonsBooking\Model\Timeframe( $this->createBookableTimeFrameIncludingCurrentDay() );
		update_post_meta( $tf->ID, \CommonsBooking\Model\Timeframe::META_ITEM_ID_LIST, [ $this->itemId ] );
		update_post_meta( $tf->ID, \CommonsBooking\Model\Timeframe::META_LOCATION_ID_LIST, [ $this->locationId ] );
		update_post_meta( $tf->ID, \CommonsBooking\Model\Timeframe::META_LOCATION_SELECTION_TYPE, \CommonsBooking\Model\Timeframe::SELECTION_ALL_ID );
		update_post_meta( $tf->ID, \CommonsBooking\Model\Timeframe::META_ITEM_SELECTION_TYPE, \CommonsBooking\Model\Timeframe::SELECTION_ALL_ID );
		update_post_meta( $tf->ID, \CommonsBooking\Model\Timeframe::META_LOCATION_CATEGORY_IDS, [ '123' ] );
		update_post_meta( $tf->ID, \CommonsBooking\Model\Timeframe::META_ITEM_CATEGORY_IDS, [ '123' ] );

		Timeframe::removeIrrelevantPostmeta( $tf );
		// especially assert, that no item ids are assigned when updating the multi-select
		Timeframe::manageTimeframeMeta( $tf->ID );
		$this->assertEmpty( get_post_meta( $tf->ID, \CommonsBooking\Model\Timeframe::META_ITEM_ID_LIST, true ) );
		$this->assertEmpty( get_post_meta( $tf->ID, \CommonsBooking\Model\Timeframe::META_LOCATION_ID_LIST, true ) );
		$this->assertEmpty( get_post_meta( $tf->ID, \CommonsBooking\Model\Timeframe::META_LOCATION_SELECTION_TYPE, true ) );
		$this->assertEmpty( get_post_meta( $tf->ID, \CommonsBooking\Model\Timeframe::META_ITEM_SELECTION_TYPE, true ) );
		$this->assertEmpty( get_post_meta( $tf->ID, \CommonsBooking\Model\Timeframe::META_LOCATION_CATEGORY_IDS, true ) );
		$this->assertEmpty( get_post_meta( $tf->ID, \CommonsBooking\Model\Timeframe::META_ITEM_CATEGORY_IDS, true ) );
	}

	public function testSetCustomColumnsData_itemAndLocation() {
		$timeframeCPT = new Timeframe();

		// regular timeframe with single item / location meta
		$bookableTF = $this->createBookableTimeFrameIncludingCurrentDay();
		$this->assertEquals( get_the_title( $this->locationId ), $this->getColumnOutput( $timeframeCPT, 'location-id', $bookableTF ) );
		$this->assertEquals( get_the_title( $this->itemId ), $this->getColumnOutput( $timeframeCPT, 'item-id', $bookableTF ) );

		// holiday for all items / locations, has no 'item-id' / 'location-id' meta
		$allHoliday = $this->createHolidayTimeframeForAllItemsAndLocations();
		delete_post_meta( $allHoliday, \CommonsBooking\Model\Timeframe::META_LOCATION_ID );
		delete_post_meta( $allHoliday, \CommonsBooking\Model\Timeframe::META_ITEM_ID );
		$this->assertEquals( 'All', $this->getColumnOutput( $timeframeCPT, 'location-id', $allHoliday ) );
		$this->assertEquals( 'All', $this->getColumnOutput( $timeframeCPT, 'item-id', $allHoliday ) );

		// holiday with a manual selection of multiple items and a single location
		$secondItem = $this->createItem( 'Second Item', 'publish' );
		update_post_meta( $allHoliday, \CommonsBooking\Model\Timeframe::META_ITEM_SELECTION_TYPE, \CommonsBooking\Model\Timeframe::SELECTION_MANUAL_ID );
		update_post_meta( $allHoliday, \CommonsBooking\Model\Timeframe::META_ITEM_ID_LIST, [ $this->itemId, $secondItem ] );
		update_post_meta( $allHoliday, \CommonsBooking\Model\Timeframe::META_LOCATION_SELECTION_TYPE, \CommonsBooking\Model\Timeframe::SELECTION_MANUAL_ID );
		update_post_meta( $allHoliday, \CommonsBooking\Model\Timeframe::META_LOCATION_ID_LIST, [ $this->locationId ] );
		$this->assertEquals( 'Multiple', $this->getColumnOutput( $timeframeCPT, 'item-id', $allHoliday ) );
		$this->assertEquals( get_the_title( $this->locationId ), $this->getColumnOutput( $timeframeCPT, 'location-id', $allHoliday ) );
	}

	public function testFilterAdminList() {
		$bookableTF = $this->createBookableTimeFrameIncludingCurrentDay();
		$holidayTF  = $this->createHolidayTimeframeForAllItemsAndLocations();
		delete_post_meta( $holidayTF, \CommonsBooking\Model\Timeframe::META_ITEM_ID );
		delete_post_meta( $holidayTF, \CommonsBooking\Model\Timeframe::META_LOCATION_ID );
		$otherItem     = $this->createItem( 'Other Item', 'publish' );
		$otherLocation = $this->createLocation( 'Other Location', 'publish' );

		// no filter set
		$this->assertEqualsCanonicalizing( [ $bookableTF, $holidayTF ], $this->getAdminListIds() );

		// timeframes with a single id and with a list of ids are both found
		$this->assertEqualsCanonicalizing( [ $bookableTF, $holidayTF ], $this->getAdminListIds( [ 'admin_filter_item' => $this->itemId ] ) );
		$this->assertEqualsCanonicalizing( [ $bookableTF, $holidayTF ], $this->getAdminListIds( [ 'admin_filter_location' => $this->locationId ] ) );

		// holiday manually assigned to another item / location only
		update_post_meta( $holidayTF, \CommonsBooking\Model\Timeframe::META_ITEM_SELECTION_TYPE, \CommonsBooking\Model\Timeframe::SELECTION_MANUAL_ID );
		update_post_meta( $holidayTF, \CommonsBooking\Model\Timeframe::META_ITEM_ID_LIST, [ strval( $otherItem ) ] );
		update_post_meta( $holidayTF, \CommonsBooking\Model\Timeframe::META_LOCATION_SELECTION_TYPE, \CommonsBooking\Model\Timeframe::SELECTION_MANUAL_ID );
		update_post_meta( $holidayTF, \CommonsBooking\Model\Timeframe::META_LOCATION_ID_LIST, [ strval( $otherLocation ) ] );
		$this->assertEquals( [ $bookableTF ], $this->getAdminListIds( [ 'admin_filter_item' => $this->itemId ] ) );
		$this->assertEquals( [ $holidayTF ], $this->getAdminListIds( [ 'admin_filter_item' => $otherItem ] ) );
		$this->assertEquals( [ $bookableTF ], $this->getAdminListIds( [ 'admin_filter_location' => $this->locationId ] ) );
		$this->assertEquals( [ $holidayTF ], $this->getAdminListIds( [ 'admin_filter_location' => $otherLocation ] ) );

		// filters are combined with AND
		$this->assertEmpty(
			$this->getAdminListIds(
				[
					'admin_filter_item'     => $this->itemId,
					'admin_filter_location' => $otherLocation,
				]
			)
		);

		// type filter
		$this->assertEquals( [ $holidayTF ], $this->getAdminListIds( [ 'admin_filter_type' => Timeframe::HOLIDAYS_ID ] ) );
	}

	/**
	 * @dataProvider provideSortableAssignments
	 */
	public function testSortAdminListByAssignment( string $column, string $singleKey, string $listKey, string $selectionKey ) {
		$create = fn( string $title ) => $column === 'item-id' ? $this->createItem( $title, 'publish' ) : $this->createLocation( $title, 'publish' );
		$postA  = $create( 'AAA' );
		$postB  = $create( 'BBB' );
		$postC  = $create( 'CCC' );

		// single assignments through the single id
		$timeframeC = $this->createBookableTimeFrameIncludingCurrentDay();
		update_post_meta( $timeframeC, $singleKey, $postC );
		$timeframeA = $this->createBookableTimeFrameIncludingCurrentDay();
		update_post_meta( $timeframeA, $singleKey, $postA );

		// holiday with only one entry in the list, is sorted by its title
		$holidayB = $this->createHolidayTimeframeForAllItemsAndLocations();
		delete_post_meta( $holidayB, $singleKey );
		update_post_meta( $holidayB, $selectionKey, \CommonsBooking\Model\Timeframe::SELECTION_MANUAL_ID );
		update_post_meta( $holidayB, $listKey, [ strval( $postB ) ] );

		// multiple entries
		$holidayMultiple = $this->createHolidayTimeframeForAllItemsAndLocations();
		delete_post_meta( $holidayMultiple, $singleKey );
		update_post_meta( $holidayMultiple, $selectionKey, \CommonsBooking\Model\Timeframe::SELECTION_MANUAL_ID );
		update_post_meta( $holidayMultiple, $listKey, [ strval( $postA ), strval( $postB ) ] );

		// all entries, but still has an outdated single id
		$holidayAll = $this->createHolidayTimeframeForAllItemsAndLocations();
		update_post_meta( $holidayAll, $singleKey, $postA );

		$this->assertSame(
			[ $timeframeA, $holidayB, $timeframeC, $holidayMultiple, $holidayAll ],
			$this->getAdminListIds(
				[],
				[
					'orderby' => $column,
					'order'   => 'asc',
				]
			)
		);
		$this->assertSame(
			[ $timeframeC, $holidayB, $timeframeA, $holidayAll, $holidayMultiple ],
			$this->getAdminListIds(
				[],
				[
					'orderby' => $column,
					'order'   => 'desc',
				]
			)
		);
	}

	public function provideSortableAssignments(): array {
		return [
			'item'     => [
				'item-id',
				\CommonsBooking\Model\Timeframe::META_ITEM_ID,
				\CommonsBooking\Model\Timeframe::META_ITEM_ID_LIST,
				\CommonsBooking\Model\Timeframe::META_ITEM_SELECTION_TYPE,
			],
			'location' => [
				'location-id',
				\CommonsBooking\Model\Timeframe::META_LOCATION_ID,
				\CommonsBooking\Model\Timeframe::META_LOCATION_ID_LIST,
				\CommonsBooking\Model\Timeframe::META_LOCATION_SELECTION_TYPE,
			],
		];
	}

	/**
	 * Runs the main query of the timeframe admin list (edit.php) with the given filters,
	 * so that filterAdminList is applied through the pre_get_posts hook.
	 *
	 * @param array $filters GET parameters set by the filter dropdowns
	 * @param array $queryArgs additional query arguments, e.g. orderby and order
	 *
	 * @return int[] ids of the listed timeframes
	 */
	private function getAdminListIds( array $filters = [], array $queryArgs = [] ): array {
		global $pagenow, $wp_the_query, $wp_query;
		$previous = [ $_GET, $pagenow, $wp_the_query, $wp_query, $GLOBALS['current_screen'] ?? null ];

		try {
			wp_set_current_user( self::USER_ID );
			set_current_screen( 'edit-' . Timeframe::getPostType() );
			$pagenow      = 'edit.php';
			$_GET         = array_merge( [ 'post_type' => Timeframe::getPostType() ], array_map( 'strval', $filters ) );
			$wp_the_query = new \WP_Query();
			$wp_query     = $wp_the_query;

			return $wp_the_query->query(
				array_merge(
					[
						'post_type'   => Timeframe::getPostType(),
						'post_status' => 'any',
						'fields'      => 'ids',
						'nopaging'    => true,
					],
					$queryArgs
				)
			);
		} finally {
			[ $_GET, $pagenow, $wp_the_query, $wp_query, $GLOBALS['current_screen'] ] = $previous;
		}
	}

	private function getColumnOutput( Timeframe $timeframeCPT, string $column, int $postId ): string {
		ob_start();
		$timeframeCPT->setCustomColumnsData( $column, $postId );
		return ob_get_clean();
	}
}
