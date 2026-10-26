<?php if ( ! defined( 'ABSPATH' ) ) exit;
/**
 * The comment thread under a chapter.
 *
 * Included by Fictbase_Comments::render(), which has already checked that this
 * reader may read the chapter and has swapped the global post for the chapter's
 * shadow post -- comment_form(), wp_list_comments() and comment_reply_link()
 * all read that global rather than taking an argument.
 *
 * @var object   $chapter  The reader's copy. Never locked; render() returns first.
 * @var object   $story
 * @var WP_Post  $shadow   The shadow post the comments hang on.
 * @var int      $post_id  Its ID.
 * @var array    $comments Approved, already through `fictbase_comment_visible`.
 * @var int      $count
 * @var bool     $open     Whether new comments are being accepted.
 */
?>
<section id="fb-comments" class="fb-comments" aria-labelledby="fb-comments-title">

	<h2 id="fb-comments-title" class="fb-comments__title">
		<?php
		if ( $count ) {
			printf(
				/* translators: %d: number of comments on the chapter */
				esc_html( _n( '%d comment', '%d comments', $count, 'fictbase' ) ),
				absint( $count )
			);
		} else {
			echo esc_html__( 'Comments', 'fictbase' );
		}
		?>
	</h2>

	<?php if ( $comments ) : ?>
		<ol class="fb-comment-list">
			<?php
			wp_list_comments( [
				'style'        => 'ol',
				'avatar_size'  => 48,
				'short_ping'   => true,
				'callback'     => [ 'Fictbase_Comments', 'render_comment' ],
				'end-callback' => [ 'Fictbase_Comments', 'render_comment_end' ],
				'max_depth'    => (int) get_option( 'thread_comments_depth', 5 ),
			], $comments );
			?>
		</ol>
	<?php elseif ( $open ) : ?>
		<p class="fb-comments__empty">
			<?php echo esc_html__( 'No comments yet. Be the first to say something.', 'fictbase' ); ?>
		</p>
	<?php endif; ?>

	<?php
	if ( $open ) {
		comment_form( [
			'title_reply'         => __( 'Leave a comment', 'fictbase' ),
			/* translators: %s: name of the commenter being replied to */
			'title_reply_to'      => __( 'Reply to %s', 'fictbase' ),
			'cancel_reply_link'   => __( 'Cancel reply', 'fictbase' ),
			'label_submit'        => __( 'Post comment', 'fictbase' ),
			'class_form'          => 'fb-comment-form',
			'class_submit'        => 'fb-btn fb-btn--primary',
			'comment_notes_before' => '',
			'comment_field'       => sprintf(
				'<p class="fb-comment-form__field"><label for="comment">%1$s</label>
				 <textarea id="comment" name="comment" rows="5" required></textarea></p>',
				esc_html__( 'Your comment', 'fictbase' )
			),
		], $post_id );
	} elseif ( $comments ) {
		// Said only when there is a thread to explain. A chapter that never had
		// comments does not need a notice announcing that it still does not.
		echo '<p class="fb-comments__closed">' . esc_html__( 'Comments are closed on this chapter.', 'fictbase' ) . '</p>';
	}
	?>

</section>
