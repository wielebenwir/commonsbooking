<?php


namespace CommonsBooking\API;

/**
 * Defines a remote API consumer, where data is pushed to.
 * GBFS feed updates can be sent via push actions to remote API consumers.
 *
 * @link https://commonsbooking.org/documentation/api/commonsbooking-api User documentation regarding configuration.
 * @link https://docs.opentripplanner.org/en/v2.2.0/UpdaterConfig/#configuring-real-time-updaters OpenTripPlanner docs for 'push updates'.
 */
readonly class Share {

	private bool $enabled;

	/**
	 * Shares constructor.
	 *
	 * @param string $name
	 * @param string $enabled 'on' or 'off'
	 * @param string $pushUrl
	 * @param string $key
	 * @param string $owner
	 */
	public function __construct(
		private string $name,
		string $enabled,
		private string $pushUrl,
		#[\SensitiveParameter] private string $key,
		private string $owner
	) {
		$this->enabled = $enabled === 'on';
	}

	/**
	 * @return string
	 */
	public function getName(): string {
		return $this->name;
	}

	/**
	 * @return bool
	 */
	public function isEnabled(): bool {
		return $this->enabled;
	}

	/**
	 * @return string
	 */
	public function getPushUrl(): string {
		return $this->pushUrl;
	}

	/**
	 * @return string
	 */
	public function getKey(): string {
		return $this->key;
	}

	/**
	 * @return string
	 */
	public function getOwner(): string {
		return $this->owner;
	}
}
