<?php
/**
 * Lightbox caption transport for gallery albums.
 *
 * Covers the template element that carries lightbox caption HTML, the core/image
 * render_block filter and the album flex gallery renderer. Escaping itself uses the
 * bootstrap stubs here; real WordPress escaping is verified in the browser.
 *
 * @package Rytkoset_Theme
 */

declare( strict_types=1 );

final class GalleryCaptionTest extends Rytkoset_Theme_Test_Case {

	private const IMAGE_BLOCK = '<figure class="wp-block-image size-large"><img src="https://rytkoset.test/a.jpg" alt=""/></figure>';

	private function register_attachment( int $id, string $title, string $caption = '', string $description = '' ): void {
		$post               = rytkoset_test_register_post( $id, 'attachment', $title );
		$post->post_content = $description;

		if ( '' !== $caption ) {
			update_post_meta( $id, '_wp_attachment_caption', $caption );
		}
	}

	private function image_block( int $id ): array {
		return array(
			'blockName' => 'core/image',
			'attrs'     => array( 'id' => $id ),
		);
	}

	// --- template helper ----------------------------------------------------

	public function test_caption_source_is_empty_without_caption(): void {
		$this->assertSame( '', rytkoset_theme_get_lightbox_caption_source_html( '' ) );
	}

	public function test_caption_source_wraps_html_in_template(): void {
		$this->assertSame(
			'<template class="pswp-caption-source"><p class="pswp-caption-content__caption">Kuva</p></template>',
			rytkoset_theme_get_lightbox_caption_source_html( '<p class="pswp-caption-content__caption">Kuva</p>' )
		);
	}

	// --- core/image render_block filter -------------------------------------

	public function test_image_block_outside_album_is_unchanged(): void {
		$this->register_attachment( 7, 'IMG_7', 'Kuvateksti' );

		$this->assertSame(
			self::IMAGE_BLOCK,
			rytkoset_theme_inject_image_caption_metadata( self::IMAGE_BLOCK, $this->image_block( 7 ) )
		);
	}

	public function test_image_block_gets_item_id_template_and_figcaption(): void {
		$GLOBALS['rytkoset_test_is_singular'] = true;
		$this->register_attachment( 7, 'IMG_7', 'Kuvateksti', 'Kuvaus' );

		$html = rytkoset_theme_inject_image_caption_metadata( self::IMAGE_BLOCK, $this->image_block( 7 ) );

		$this->assertSame(
			'<figure data-pswp-item-id="7" class="wp-block-image size-large"><img src="https://rytkoset.test/a.jpg" alt=""/>'
			. '<template class="pswp-caption-source"><p class="pswp-caption-content__caption">Kuvateksti</p>'
			. '<div class="pswp-caption-content__description"><p>Kuvaus</p></div></template>'
			. '<figcaption class="wp-element-caption"><p class="pswp-caption-content__caption">Kuvateksti</p></figcaption></figure>',
			$html
		);
		$this->assertStringNotContainsString( 'data-pswp-caption-html', $html );
	}

	public function test_existing_figcaption_is_refreshed_and_template_precedes_it(): void {
		$GLOBALS['rytkoset_test_is_singular'] = true;
		$this->register_attachment( 7, 'IMG_7', 'Uusi' );

		$html = rytkoset_theme_inject_image_caption_metadata(
			'<figure class="wp-block-image"><img src="a.jpg" alt=""/><figcaption class="wp-element-caption">Vanha</figcaption></figure>',
			$this->image_block( 7 )
		);

		$this->assertStringNotContainsString( 'Vanha', $html );
		$this->assertStringEndsWith(
			'<template class="pswp-caption-source"><p class="pswp-caption-content__caption">Uusi</p></template>'
			. '<figcaption class="wp-element-caption"><p class="pswp-caption-content__caption">Uusi</p></figcaption></figure>',
			$html
		);
	}

	public function test_legacy_caption_attribute_does_not_skip_template(): void {
		$GLOBALS['rytkoset_test_is_singular'] = true;
		$this->register_attachment( 7, 'IMG_7', 'Kuvateksti' );

		$html = rytkoset_theme_inject_image_caption_metadata(
			'<figure class="wp-block-image" data-pswp-caption-html="Vanha" data-pswp-item-id="7"><img src="a.jpg" alt=""/></figure>',
			$this->image_block( 7 )
		);

		$this->assertSame( 1, substr_count( $html, 'data-pswp-item-id=' ) );
		$this->assertSame( 1, substr_count( $html, '<template class="pswp-caption-source">' ) );
	}

	public function test_description_only_caption_goes_before_closing_figure(): void {
		$GLOBALS['rytkoset_test_is_singular'] = true;
		$this->register_attachment( 7, '', '', 'Kuvaus' );

		$html = rytkoset_theme_inject_image_caption_metadata( self::IMAGE_BLOCK . "\n", $this->image_block( 7 ) );

		$this->assertStringNotContainsString( '<figcaption', $html );
		$this->assertStringEndsWith(
			'<template class="pswp-caption-source"><div class="pswp-caption-content__description"><p>Kuvaus</p></div></template></figure>' . "\n",
			$html
		);
	}

	public function test_markup_after_figure_does_not_block_caption_insertion(): void {
		$GLOBALS['rytkoset_test_is_singular'] = true;
		$this->register_attachment( 7, 'IMG_7', 'Kuvateksti' );

		$html = rytkoset_theme_inject_image_caption_metadata( self::IMAGE_BLOCK . '<!-- loppu -->', $this->image_block( 7 ) );

		$this->assertStringEndsWith(
			'<template class="pswp-caption-source"><p class="pswp-caption-content__caption">Kuvateksti</p></template>'
			. '<figcaption class="wp-element-caption"><p class="pswp-caption-content__caption">Kuvateksti</p></figcaption></figure><!-- loppu -->',
			$html
		);
	}

	public function test_block_without_figure_is_unchanged(): void {
		$GLOBALS['rytkoset_test_is_singular'] = true;
		$this->register_attachment( 7, 'IMG_7', 'Kuvateksti' );

		$this->assertSame( '<p>Ei kuvaa</p>', rytkoset_theme_inject_image_caption_metadata( '<p>Ei kuvaa</p>', $this->image_block( 7 ) ) );
	}

	/**
	 * Replacement-pattern sequences in captions must stay literal on both figcaption paths.
	 */
	public function test_backreference_sequences_in_caption_stay_literal(): void {
		$GLOBALS['rytkoset_test_is_singular'] = true;
		$caption                              = 'Hinta $1 ja \\1 ja ${2} ja \\\\';
		$this->register_attachment( 7, 'IMG_7', $caption );

		$appended = rytkoset_theme_inject_image_caption_metadata( self::IMAGE_BLOCK, $this->image_block( 7 ) );
		$replaced = rytkoset_theme_inject_image_caption_metadata(
			'<figure class="wp-block-image"><img src="a.jpg" alt=""/><figcaption>Vanha</figcaption></figure>',
			$this->image_block( 7 )
		);

		foreach ( array( $appended, $replaced ) as $html ) {
			$this->assertSame( 2, substr_count( $html, $caption ), $html );
			$this->assertStringContainsString( '<img src=', $html );
		}
	}

	// --- album flex gallery renderer ----------------------------------------

	public function test_flex_gallery_puts_template_inside_anchor(): void {
		$GLOBALS['rytkoset_test_is_singular']            = true;
		$GLOBALS['rytkoset_test_attachment_image_src'][7] = array( 'https://rytkoset.test/a.jpg', 1200, 800 );
		$this->register_attachment( 7, 'IMG_7', 'Kuvateksti', 'Kuvaus' );

		$html = rytkoset_theme_render_album_gallery_block(
			'<figure class="wp-block-gallery"></figure>',
			array(
				'blockName'   => 'core/gallery',
				'innerBlocks' => array( $this->image_block( 7 ) ),
			)
		);

		$this->assertStringNotContainsString( 'data-pswp-caption-html', $html );
		$this->assertStringContainsString(
			'<div class="album-gallery-flex__caption"><p class="pswp-caption-content__caption">Kuvateksti</p></div>'
			. '<template class="pswp-caption-source"><p class="pswp-caption-content__caption">Kuvateksti</p>'
			. '<div class="pswp-caption-content__description"><p>Kuvaus</p></div></template></a>',
			$html
		);
	}
}
