<?php

class OpenIzi_Util_Test extends OpenIzi_TestCase {

	public function test_amounts_are_exact() {
		$this->assertSame( 1999, OpenIzi_Util::to_cents( '19.99' ) );
		$this->assertSame( 1999, OpenIzi_Util::to_cents( 19.99 ) );
		$this->assertSame( 10, OpenIzi_Util::to_cents( '0.1' ) );
		$this->assertSame( 50000, OpenIzi_Util::to_cents( '500.0000' ) );
		$this->assertSame( 50000, OpenIzi_Util::to_cents( 500 ) );
		foreach ( array( '19.999', '1,50', '-5', '', null, array(), '1e3' ) as $invalid ) {
			$this->assertNull( OpenIzi_Util::to_cents( $invalid ) );
		}
		$this->assertSame( '1234.05', OpenIzi_Util::from_cents( 123405 ) );
	}

	public function test_phone_numbers_are_reduced_to_nine_digits() {
		foreach ( array( '841234567', '84 123 4567', '+258 84 123 4567', '00258841234567', '258841234567' ) as $phone ) {
			$this->assertSame( '841234567', OpenIzi_Util::normalise_phone( $phone ) );
		}
		foreach ( array( '811234567', '84123456', '8412345678', '21123456', '', null, array() ) as $phone ) {
			$this->assertSame( '', OpenIzi_Util::normalise_phone( $phone ) );
		}
		$this->assertSame( '84*****67', OpenIzi_Util::mask_phone( '841234567' ) );
	}

	public function test_dates_follow_the_bank_and_not_the_server() {
		// 22:30 UTC is already the next day in Maputo.
		$late = strtotime( '2026-12-31 22:30:00 UTC' );
		$this->assertSame( '2027-01-01', OpenIzi_Util::bank_date( 0, $late ) );
		$this->assertSame( '2027-01-04', OpenIzi_Util::bank_date( 3, $late ) );
		$this->assertSame( '2026-12-31', OpenIzi_Util::bank_date( 0, $late - HOUR_IN_SECONDS ) );
	}
}
