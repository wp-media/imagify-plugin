<?php
declare(strict_types=1);

namespace Imagify\Backup;

use Imagify\Dependencies\League\Container\ServiceProvider\AbstractServiceProvider;

/**
 * Service provider for the Backup module.
 */
class ServiceProvider extends AbstractServiceProvider {

	/**
	 * Services provided by this provider.
	 *
	 * @var array
	 */
	protected $provides = [
		FolderRules::class,
		Storage::class,
		Preview::class,
		RulesCheck::class,
		NetworkUpkeep::class,
		Subscriber::class,
		NetworkSubscriber::class,
	];

	/**
	 * Subscribers provided by this provider.
	 *
	 * @var array
	 */
	public $subscribers = [
		Subscriber::class,
		NetworkSubscriber::class,
	];

	/**
	 * Check if the service provider provides a specific service.
	 *
	 * @param string $id The id of the service.
	 *
	 * @return bool
	 */
	public function provides( string $id ): bool {
		return in_array( $id, $this->provides, true );
	}

	/**
	 * Registers the provided classes.
	 *
	 * @return void
	 */
	public function register(): void {
		$this->getContainer()->addShared( FolderRules::class );

		$this->getContainer()->addShared( Storage::class )
			->addArgument( FolderRules::class );

		$this->getContainer()->addShared( Preview::class )
			->addArgument( Storage::class );

		$this->getContainer()->addShared( RulesCheck::class )
			->addArgument( Storage::class );

		$this->getContainer()->addShared( NetworkUpkeep::class )
			->addArgument( Storage::class )
			->addArgument( RulesCheck::class );

		$this->getContainer()->addShared( Subscriber::class )
			->addArgument( Storage::class )
			->addArgument( Preview::class )
			->addArgument( RulesCheck::class );

		$this->getContainer()->addShared( NetworkSubscriber::class )
			->addArgument( NetworkUpkeep::class );
	}

	/**
	 * Returns the subscribers array.
	 *
	 * @return array
	 */
	public function get_subscribers(): array {
		return $this->subscribers;
	}
}
