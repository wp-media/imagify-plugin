<?php
declare( strict_types=1 );

namespace Imagify\Tests\Unit\classes\WriteFile\IISSelfHealSubscriber;

use Imagify\Tests\Unit\TestCase;
use Imagify\WriteFile\IISSelfHealSubscriber;

/**
 * Tests for \Imagify\WriteFile\IISSelfHealSubscriber::maybe_self_heal_static_content().
 *
 * @covers \Imagify\WriteFile\IISSelfHealSubscriber::maybe_self_heal_static_content
 * @group  WriteFile
 */
class MaybeSelfHealStaticContentTest extends TestCase {

	/**
	 * A site already on (or past) FIXED_IN_VERSION never ran the broken code, so the
	 * migration must bail out before touching the WebP/AVIF writers.
	 */
	public function testBailsOutWhenSiteIsAlreadyOnFixedVersion() {
		$subscriber = new IISSelfHealSubscriber();

		$this->assertNull( $subscriber->maybe_self_heal_static_content( '2.3.5', '2.3.5' ) );
		$this->assertNull( $subscriber->maybe_self_heal_static_content( '2.4.0', '2.4.0' ) );
	}
}
