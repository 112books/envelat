<?php
class SpaceNoteTest extends Envelat_TestCase {

	private function page( string $space, string $note ): string {
		$id = $this->event( array( 'envelat_start' => '2030-01-09 19:00' ) );
		wp_set_object_terms( $id, $space, 'envelat_space' );
		$term = get_term_by( 'name', $space, 'envelat_space' );
		update_term_meta( $term->term_id, 'envelat_note', $note );
		return envelat_single_data( $id );
	}

	public function test_a_space_with_a_note_gets_a_focusable_tip(): void {
		$html = $this->page( 'Sala gran', "Per l'edifici central, a la dreta. <b>x</b>" );
		$this->assertStringContainsString( 'class="envelat-tip" tabindex="0" aria-describedby=', $html );
		$this->assertStringContainsString( 'role="tooltip"', $html );
		$this->assertStringContainsString( 'a la dreta.', $html );
		$this->assertStringNotContainsString( '<b>x</b>', $html );
	}

	public function test_a_space_without_a_note_is_plain_text(): void {
		$html = $this->page( 'Aula', '' );
		$this->assertStringContainsString( 'Where:</strong> Aula</p>', $html );
		$this->assertStringNotContainsString( 'envelat-tip', $html );
	}
}
