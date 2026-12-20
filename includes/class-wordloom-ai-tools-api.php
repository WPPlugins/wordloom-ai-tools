<?php
/**
 * Server-side client for the Wordloom AI API, shared by alt text and the Abilities API integration.
 *
 * @package WordloomAITools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Wordloom AI API client.
 */
class Wordloom_AI_Tools_API {

	/**
	 * Send a request to the Wordloom AI API.
	 *
	 * @param array $body    Request body (task and task-specific fields).
	 * @param int   $timeout Timeout in seconds.
	 * @return array{status:int,body:array}
	 */
	public static function request( array $body, $timeout = 90 ) {
		/**
		 * Filter the authentication sent to the AI API. Wordloom AI Pro adds its license key here.
		 *
		 * @param array $auth Default: the site URL for the free allowance.
		 */
		$auth = (array) apply_filters( 'wordloom_ai_tools_auth', array( 'site' => home_url() ) );

		$response = wp_remote_post(
			WORDLOOM_AI_TOOLS_ENDPOINT,
			array(
				'timeout' => $timeout,
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode( array_merge( $auth, $body ) ),
			)
		);

		if ( is_wp_error( $response ) ) {
			return array(
				'status' => 502,
				'body'   => array( 'error' => __( 'Could not reach the Wordloom AI service. Please try again.', 'wordloom-ai-tools' ) ),
			);
		}

		$status  = (int) wp_remote_retrieve_response_code( $response );
		$decoded = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( ! is_array( $decoded ) ) {
			$decoded = array( 'error' => __( 'The AI service returned an unexpected response.', 'wordloom-ai-tools' ) );
		}

		return array(
			'status' => $status ? $status : 502,
			'body'   => $decoded,
		);
	}

	/**
	 * Turn a failed API response into a WP_Error that explains what to do next.
	 *
	 * @param array $result Result of request().
	 * @return WP_Error
	 */
	public static function to_error( array $result ) {
		$body    = $result['body'];
		$code    = isset( $body['code'] ) ? (string) $body['code'] : 'request_failed';
		$message = isset( $body['error'] ) ? (string) $body['error'] : __( 'The AI request failed.', 'wordloom-ai-tools' );
		$url     = $body['upgrade_url'] ?? ( $body['buy_url'] ?? '' );

		if ( '' !== $url && in_array( $code, array( 'free_exhausted', 'free_ip_limit', 'free_busy', 'credits_exhausted', 'pro_required' ), true ) ) {
			/* translators: %s: URL of the Wordloom AI pricing page. */
			$message .= ' ' . sprintf( __( 'More AI actions: %s', 'wordloom-ai-tools' ), $url );
		}

		return new WP_Error(
			'wordloom_' . sanitize_key( $code ),
			$message,
			array(
				'status'      => $result['status'],
				'upgrade_url' => $url,
			)
		);
	}

	/**
	 * Remaining allowance in a compact form: free plan counters or Pro credits.
	 *
	 * @param array $body API response body.
	 * @return array|null
	 */
	public static function allowance( array $body ) {
		if ( ! empty( $body['credits'] ) && is_array( $body['credits'] ) ) {
			return array(
				'plan' => 'pro',
				'left' => (int) ( $body['credits']['total_left'] ?? 0 ),
			);
		}

		if ( ! empty( $body['free'] ) && is_array( $body['free'] ) ) {
			return array(
				'plan'      => 'free',
				'left'      => (int) ( $body['free']['left'] ?? 0 ),
				'allowance' => (int) ( $body['free']['allowance'] ?? 0 ),
				'month'     => (string) ( $body['free']['month'] ?? '' ),
			);
		}

		return null;
	}
}
