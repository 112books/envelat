<?php
class PostDateTest extends Envelat_TestCase {

	private function date_block( int $post ): string {
		$block = new WP_Block( array( 'blockName' => 'core/post-date' ), array( 'postId' => $post ) );
		return (string) apply_filters( 'render_block_core/post-date', '<time>28</time>', array(), $block );
	}

	public function test_events_do_not_show_the_publication_date(): void {
		$this->assertSame( '', $this->date_block( $this->event() ) );
	}

	public function test_other_posts_keep_it(): void {
		$post = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'Notícia' ) );
		$this->assertSame( '<time>28</time>', $this->date_block( $post ) );
	}

	public function test_the_separator_left_alone_goes_too_but_real_content_stays(): void {
		$group = array( 'blockName' => 'core/group', 'innerBlocks' => array( array( 'blockName' => 'core/post-date' ) ) );
		$this->go_to_event( $this->event() );
		$this->assertSame( '', envelat_hide_date_group( "<div><p>\u{00B7}</p></div>", $group ) );
		$this->assertSame( '<div><p>Per Anna</p></div>', envelat_hide_date_group( '<div><p>Per Anna</p></div>', $group ) );
		$this->assertSame( "<div><p>\u{00B7}</p></div>", envelat_hide_date_group( "<div><p>\u{00B7}</p></div>", array( 'innerBlocks' => array() ) ) );
	}

	private function go_to_event( int $id ): void {
		$GLOBALS['wp_query'] = $GLOBALS['wp_the_query'] = new WP_Query( array( 'p' => $id, 'post_type' => 'envelat_event' ) );
	}
}
