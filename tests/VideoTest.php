<?php
class VideoTest extends Envelat_TestCase {

	public function test_youtube_and_vimeo_addresses_become_privacy_friendly_players(): void {
		foreach ( array( 'https://www.youtube.com/watch?v=dQw4w9WgXcQ&t=10', 'https://youtu.be/dQw4w9WgXcQ?si=x', 'https://m.youtube.com/shorts/dQw4w9WgXcQ', 'https://youtube.com/embed/dQw4w9WgXcQ' ) as $url ) {
			$this->assertSame( 'https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ', envelat_video_player( $url ), $url );
		}
		$this->assertSame( 'https://player.vimeo.com/video/76979871?dnt=1', envelat_video_player( 'https://vimeo.com/76979871' ) );
		$this->assertSame( 'https://player.vimeo.com/video/76979871?dnt=1&h=abc123', envelat_video_player( 'https://vimeo.com/76979871/abc123' ) );
	}

	public function test_anything_else_is_not_a_video(): void {
		foreach ( array( '', 'https://example.org/watch?v=dQw4w9WgXcQ', 'https://youtube.com.evil.test/watch?v=dQw4w9WgXcQ', 'https://www.youtube.com/watch?v=<script>', 'javascript:alert(1)', 'https://vimeo.com/about' ) as $url ) {
			$this->assertSame( '', envelat_video_player( $url ), $url );
		}
	}

	public function test_the_field_is_saved_only_when_valid_and_shown_without_loading(): void {
		$event = $this->event( array( 'envelat_start' => '2030-01-09 19:00' ) );
		envelat_save_fields( $event, array( 'start' => '2030-01-09 19:00', 'video' => 'https://youtu.be/dQw4w9WgXcQ' ) );
		$html = envelat_single_data( $event );
		$this->assertStringContainsString( 'data-envelat-embed=', $html );
		$this->assertStringNotContainsString( '<iframe', $html );
		// Desar sense el camp (edició ràpida, importador) no l'esborra.
		envelat_save_fields( $event, array( 'start' => '2030-01-09 19:00' ) );
		$this->assertNotSame( '', get_post_meta( $event, 'envelat_video', true ) );
		envelat_save_fields( $event, array( 'start' => '2030-01-09 19:00', 'video' => 'https://example.org/x' ) );
		$this->assertSame( '', get_post_meta( $event, 'envelat_video', true ) );
	}
}
