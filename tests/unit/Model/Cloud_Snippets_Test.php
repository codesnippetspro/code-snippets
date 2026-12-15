<?php

namespace Code_Snippets\Model;

use Code_Snippets\UnitTestCase;

/**
 * Tests for Cloud_Snippets normalisation of cloud API payloads.
 *
 * @group cloud
 */
class Cloud_Snippets_Test extends UnitTestCase {

	/**
	 * What a description of '<strong>Allowed</strong><script>alert("unsafe")</script>' may become once sanitized.
	 * WordPress 7.2 removes a script element with its contents; earlier versions keep the text inside it.
	 *
	 * @var string[]
	 */
	private const SANITIZED_DESCRIPTIONS = [ '<strong>Allowed</strong>', '<strong>Allowed</strong>alert("unsafe")' ];


	/**
	 * A full response envelope is normalised into snippets and pagination metadata.
	 *
	 * @return void
	 */
	public function test_normalizes_full_envelope(): void {
		$result = Cloud_Snippets::unpack_api_response(
			[
				'snippets'          => [
					[
						'id'   => 1,
						'name' => 'First',
					],
					[
						'id'   => 2,
						'name' => 'Second',
					],
				],
				'meta'              => [
					'total'       => 42,
					'total_pages' => 5,
					'page'        => 3,
				],
				'available_filters' => [
					'types' => [
						[
							'id'   => 2,
							'name' => 'PHP',
						],
					],
				],
				'cloud_id_rev'      => [ '1' => 7 ],
			]
		);

		$this->assertCount( 2, $result->snippets );
		$this->assertContainsOnlyInstancesOf( Cloud_Snippet::class, $result->snippets );
		$this->assertSame( 42, $result->total_snippets );
		$this->assertSame( 5, $result->total_pages );
		$this->assertSame( 2, $result->page, 'Page should be stored as a zero-based offset of the API page.' );
		$this->assertNotEmpty( $result->available_filters );
		$this->assertSame( [ '1' => 7 ], $result->cloud_id_rev );
	}

	/**
	 * Snippets are read from the `snippets` key of the envelope.
	 *
	 * @return void
	 */
	public function test_reads_snippets_key(): void {
		$result = Cloud_Snippets::unpack_api_response(
			[
				'snippets' => [
					[
						'id'   => 1,
						'name' => 'Only',
					],
				],
				'meta'     => [ 'total' => 1 ],
			]
		);

		$this->assertCount( 1, $result->snippets );
		$this->assertSame( 1, $result->total_snippets );
	}

	/**
	 * The `snippets` key is authoritative; a legacy `data` key is ignored.
	 *
	 * @return void
	 */
	public function test_legacy_data_key_is_ignored(): void {
		$result = Cloud_Snippets::unpack_api_response(
			[
				'data'     => [
					[
						'id'   => 1,
						'name' => 'A',
					],
					[
						'id'   => 2,
						'name' => 'B',
					],
				],
				'snippets' => [
					[
						'id'   => 9,
						'name' => 'Used',
					],
				],
				'meta'     => [ 'total' => 1 ],
			]
		);

		$this->assertCount( 1, $result->snippets );
	}

	/**
	 * A bare list of snippets, without the response envelope, yields no snippets.
	 *
	 * Guards against regressing to passing the unpacked `data` array straight into the model:
	 * such an array has no `data`/`snippets`/`meta` keys and normalises to an empty result,
	 * which is what made cloud search return nothing.
	 *
	 * @return void
	 */
	public function test_bare_list_without_envelope_yields_no_snippets(): void {
		$result = Cloud_Snippets::unpack_api_response(
			[
				[
					'id'   => 1,
					'name' => 'First',
				],
				[
					'id'   => 2,
					'name' => 'Second',
				],
			]
		);

		$this->assertCount( 0, $result->snippets );
		$this->assertSame( 0, $result->total_snippets );
	}

	/**
	 * Null and empty payloads respond with null.
	 *
	 * @return void
	 */
	public function test_empty_input_returns_null(): void {
		$result = Cloud_Snippets::unpack_api_response( [] );
		$this->assertNull( $result );
	}

	/**
	 * An error reply carries its details under `data`, which must not be read as snippets.
	 *
	 * @return void
	 */
	public function test_error_reply_yields_no_snippets(): void {
		$result = Cloud_Snippets::unpack_api_response(
			[
				'success' => false,
				'message' => 'Validation failed, please refer to the errors in the data object.',
				'data'    => [ 's_method' => [ 'The selected s method is invalid.' ] ],
			]
		);

		$this->assertInstanceOf( Cloud_Snippets::class, $result );
		$this->assertSame( [], $result->snippets );
		$this->assertSame( 0, $result->total_snippets );
	}

	/**
	 * Passing null results in a null result.
	 *
	 * @return void
	 */
	public function test_null_input_returns_null(): void {
		$result = Cloud_Snippets::unpack_api_response( null );
		$this->assertNull( $result );
	}

	/**
	 * Snippet data without a `meta` block keeps the default totals and filters.
	 *
	 * @return void
	 */
	public function test_missing_meta_keeps_default_totals(): void {
		$result = Cloud_Snippets::unpack_api_response(
			[
				'snippets' => [
					[
						'id'   => 1,
						'name' => 'Lonely',
					],
				],
			]
		);

		$this->assertCount( 1, $result->snippets );
		$this->assertSame( 0, $result->total_snippets );
		$this->assertSame( 0, $result->page );
		$this->assertSame( [], $result->available_filters );
	}

	/**
	 * Descriptions are sanitised by the model itself, whichever path constructs it.
	 *
	 * @return void
	 */
	public function test_model_sanitizes_description_value(): void {
		$snippet = new Cloud_Snippet( [ 'description' => '<strong>Allowed</strong><script>alert("unsafe")</script>' ] );
		$this->assertContains( $snippet->description, self::SANITIZED_DESCRIPTIONS );

		$snippet->description = [ 'nested' ];
		$this->assertSame( '', $snippet->description );
	}

	/**
	 * Collection hydration sanitises remote description markup.
	 *
	 * @return void
	 */
	public function test_collection_hydration_sanitizes_descriptions(): void {
		$result = new Cloud_Snippets(
			[
				'snippets' => [
					[ 'description' => '<strong>Allowed</strong><script>alert("unsafe")</script>' ],
				],
			]
		);

		$this->assertContains( $result->snippets[0]->description, self::SANITIZED_DESCRIPTIONS );
	}

	/**
	 * Remote descriptions are sanitised and normalised while unpacking the response.
	 *
	 * @return void
	 */
	public function test_remote_descriptions_are_sanitized_during_decode(): void {
		$result = Cloud_Snippets::unpack_api_response(
			[
				'snippets' => [
					[ 'description' => '<strong>Allowed</strong><script>alert("unsafe")</script>' ],
					[ 'description' => 123 ],
					[ 'description' => [ 'nested' ] ],
				],
			]
		);

		$this->assertContains( $result->snippets[0]->description, self::SANITIZED_DESCRIPTIONS );
		$this->assertSame( '123', $result->snippets[1]->description );
		$this->assertSame( '', $result->snippets[2]->description );
	}

	/**
	 * Snippet entries that are not lists of fields decode into empty snippets.
	 *
	 * @return void
	 */
	public function test_scalar_snippet_entries_decode_into_default_snippets(): void {
		$result = Cloud_Snippets::unpack_api_response( [ 'snippets' => [ 'unexpected', 42 ] ] );

		$this->assertCount( 2, $result->snippets );
		$this->assertSame( '', $result->snippets[0]->name );
		$this->assertSame( '', $result->snippets[1]->description );
	}

	/**
	 * String fields coerce scalar values and fall back to an empty string for
	 * non-scalar values, so malformed remote data never reaches the frontend.
	 *
	 * @return void
	 */
	public function test_string_fields_normalise_non_string_values(): void {
		$snippet = new Cloud_Snippet(
			[
				'name'      => 123,
				'scope'     => [ 'not', 'a', 'string' ],
				'code'      => 4.5,
				'codevault' => null,
				'wp_tested' => [ 'nested' => 'array' ],
				'created'   => false,
				'updated'   => 20260101,
			]
		);

		$this->assertSame( '123', $snippet->name );
		$this->assertSame( '', $snippet->scope );
		$this->assertSame( '4.5', $snippet->code );
		$this->assertSame( '', $snippet->codevault );
		$this->assertSame( '', $snippet->wp_tested );
		$this->assertSame( '', $snippet->created );
		$this->assertSame( '20260101', $snippet->updated );
	}

	/**
	 * The page size is read from the meta block alongside the other counts.
	 *
	 * @return void
	 */
	public function test_reads_per_page_from_meta(): void {
		$result = Cloud_Snippets::unpack_api_response(
			[
				'snippets' => [],
				'meta'     => [
					'total'       => 60,
					'total_pages' => 3,
					'page'        => 1,
					'per_page'    => 20,
				],
			]
		);

		$this->assertSame( 20, $result->per_page );
	}

	/**
	 * A requested page size wins over the reported one, so callers can compare it
	 * against a later request even when an older cloud omits it from the meta.
	 *
	 * @return void
	 */
	public function test_requested_per_page_overrides_meta(): void {
		$without_meta = Cloud_Snippets::unpack_api_response( [ 'snippets' => [] ], 1, 50 );
		$this->assertSame( 50, $without_meta->per_page );

		$with_meta = Cloud_Snippets::unpack_api_response(
			[
				'snippets' => [],
				'meta'     => [ 'per_page' => 20 ],
			],
			1,
			50
		);
		$this->assertSame( 50, $with_meta->per_page );
	}

	/**
	 * Page size defaults to zero when neither the response nor the caller states one.
	 *
	 * @return void
	 */
	public function test_per_page_defaults_to_zero(): void {
		$result = Cloud_Snippets::unpack_api_response( [ 'snippets' => [] ] );

		$this->assertSame( 0, $result->per_page );
	}
}
