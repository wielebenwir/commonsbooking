<?php

namespace CommonsBooking\Tests\Repository;

use CommonsBooking\Helper\Helper;
use CommonsBooking\Model\Restriction as RestrictionModel;
use CommonsBooking\Repository\Restriction;
use CommonsBooking\Wordpress\CustomPostType\Restriction as RestrictionPostType;
use CommonsBooking\Tests\Wordpress\CustomPostTypeTest;
use PHPUnit\Framework\TestCase;

class RestrictionTest extends CustomPostTypeTest {


	protected $timeframeId;
	protected $restrictionId;
	private $oldDateFormat;
	private $frenchLocale;

	/**
	 * We cannot test the getting for items and locations separately, because the filterPosts method in the restriction repository will filter
	 * out queries where we are not searching for both the item and the corresponding location.
	 *
	 * @see \CommonsBooking\Repository\Restriction::filterPosts()
	 *
	 * @return void
	 * @throws \Exception
	 */
	public function testGetByItemAndLocation() {
		$restrictions = Restriction::get( [ $this->locationId ], [ $this->itemId ] );
		$this->assertIsArray( $restrictions );
		$this->assertEquals( 1, count( $restrictions ) );
		$this->assertEquals( $this->restrictionId, $restrictions[0]->ID );
	}

	/**
	 * Regression test: with a non-German locale and the d/m/Y date format, a day > 12
	 * was deleted on save and a day <= 12 had day and month swapped.
	 */
	public function testSaveRestrictionWithDayFirstDateFormat() {
		add_filter( 'locale', $this->frenchLocale );
		update_option( 'date_format', 'd/m/Y' );
		$restrictionId = $this->createRestriction( RestrictionModel::TYPE_REPAIR, $this->locationId, $this->itemId, strtotime( self::CURRENT_DATE ), null );

		( new RestrictionPostType() )->registerMetabox();
		cmb2_get_metabox( RestrictionPostType::getPostType() . '-custom-fields' )->save_fields(
			$restrictionId,
			'post',
			[
				RestrictionModel::META_START => [
					'date' => '09/11/2026',
					'time' => '00:00',
				],
				RestrictionModel::META_END   => [
					'date' => '16/11/2026',
					'time' => '23:55',
				],
			]
		);

		$this->assertEquals( strtotime( '2026-11-09 00:00' ), get_post_meta( $restrictionId, RestrictionModel::META_START, true ) );
		$this->assertEquals( strtotime( '2026-11-16 23:55' ), get_post_meta( $restrictionId, RestrictionModel::META_END, true ) );
	}

	public function testDatepickerDateFormatUsesNumericDateFormatOnly() {
		add_filter( 'locale', $this->frenchLocale );
		update_option( 'date_format', 'Y-m-d' );
		$this->assertSame( 'Y-m-d', Helper::getDatepickerDateFormat() );
		update_option( 'date_format', 'j F Y' ); // month names can't be parsed back
		$this->assertSame( 'd/m/Y', Helper::getDatepickerDateFormat() );
	}



	protected function setUp(): void {
		parent::setUp();
		$this->oldDateFormat = get_option( 'date_format' );
		$this->frenchLocale  = fn() => 'fr_FR';
		$this->timeframeId   = $this->createBookableTimeFrameIncludingCurrentDay();
		$this->restrictionId = $this->createRestriction(
			'hint',
			$this->locationId,
			$this->itemId,
			strtotime( self::CURRENT_DATE ),
			strtotime( '+1 day', strtotime( self::CURRENT_DATE ) )
		);
	}

	protected function tearDown(): void {
		// BaseTestCase does not roll back options or hooks, so restore them for later tests
		remove_filter( 'locale', $this->frenchLocale );
		update_option( 'date_format', $this->oldDateFormat );
		parent::tearDown();
	}
}
