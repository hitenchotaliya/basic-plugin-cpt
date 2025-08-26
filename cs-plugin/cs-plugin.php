<?php
/*
Plugin Name: My Custom Library
Description: Custom CPTs for Books and Authors with Meta, Shortcode, and REST API
Version: 1.0
Author: Hiten
*/

// =============================
// Register CPTs
// =============================
function mylibrary_register_cpts()
{
    // Book CPT
    register_post_type('book', [
        'label' => 'Books',
        'public' => true,
        'supports' => ['title', 'thumbnail'],
        'show_in_rest' => true,
    ]);

    // Author CPT
    register_post_type('author', [
        'label' => 'Authors',
        'public' => true,
        'supports' => ['title', 'thumbnail'],
        'show_in_rest' => true,
    ]);
}
add_action('init', 'mylibrary_register_cpts');

// =============================
// Meta Boxes
// =============================
function mylibrary_add_meta_boxes()
{
    // Book fields
    add_meta_box('book_details', 'Book Details', 'mylibrary_book_meta_box', 'book');
    // Author fields
    add_meta_box('author_details', 'Author Details', 'mylibrary_author_meta_box', 'author');
}
add_action('add_meta_boxes', 'mylibrary_add_meta_boxes');

// Book Meta Box
function mylibrary_book_meta_box($post)
{
    $isbn   = get_post_meta($post->ID, '_isbn', true);
    $year   = get_post_meta($post->ID, '_publish_year', true);
    $author = get_post_meta($post->ID, '_author_id', true);

    // Dropdown of authors
    $authors = get_posts(['post_type' => 'author', 'numberposts' => -1]);
?>
    <p>
        <label>ISBN:</label><br>
        <input type="text" name="isbn" value="<?php echo esc_attr($isbn); ?>" />
    </p>
    <p>
        <label>Publish Year:</label><br>
        <input type="number" name="publish_year" value="<?php echo esc_attr($year); ?>" />
    </p>
    <p>
        <label>Author:</label><br>
        <select name="author_id">
            <option value="">-- Select Author --</option>
            <?php foreach ($authors as $a): ?>
                <option value="<?php echo $a->ID; ?>" <?php selected($author, $a->ID); ?>>
                    <?php echo esc_html($a->post_title); ?>
                </option>
            <?php endforeach; ?>
        </select>
    </p>
<?php
}

// Author Meta Box
function mylibrary_author_meta_box($post)
{
    $email = get_post_meta($post->ID, '_author_email', true);
?>
    <p>
        <label>Email:</label><br>
        <input type="email" name="author_email" value="<?php echo esc_attr($email); ?>" required />
    </p>
<?php
}

// Save Meta Fields
function mylibrary_save_meta($post_id)
{
    if (array_key_exists('isbn', $_POST)) {
        update_post_meta($post_id, '_isbn', sanitize_text_field($_POST['isbn']));
    }
    if (array_key_exists('publish_year', $_POST)) {
        update_post_meta($post_id, '_publish_year', intval($_POST['publish_year']));
    }
    if (array_key_exists('author_id', $_POST)) {
        update_post_meta($post_id, '_author_id', intval($_POST['author_id']));
    }
    if (array_key_exists('author_email', $_POST)) {
        update_post_meta($post_id, '_author_email', sanitize_email($_POST['author_email']));
    }
}
add_action('save_post', 'mylibrary_save_meta');

// =============================
// Shortcode [author_book author="ID"]
// =============================
function mylibrary_author_books_shortcode($atts)
{
    $atts = shortcode_atts(['author' => 0], $atts);
    $author_id = intval($atts['author']);

    if (!$author_id) return "No author ID provided.";

    $books = get_posts([
        'post_type' => 'book',
        'meta_key' => '_author_id',
        'meta_value' => $author_id,
        'numberposts' => -1
    ]);

    if (!$books) return "No books found.";

    $output = "<ul class='author-books'>";
    foreach ($books as $book) {
        $isbn = get_post_meta($book->ID, '_isbn', true);
        $year = get_post_meta($book->ID, '_publish_year', true);
        $output .= "<li><strong>{$book->post_title}</strong> (ISBN: $isbn, Year: $year)</li>";
    }
    $output .= "</ul>";

    return $output;
}
add_shortcode('author_book', 'mylibrary_author_books_shortcode');

// =============================
// REST API
// =============================
function mylibrary_register_api_routes()
{
    // All books
    register_rest_route('custom/v1', '/books', [
        'methods' => 'GET',
        'callback' => 'mylibrary_api_get_books',
    ]);

    // Author + books
    register_rest_route('custom/v1', '/author/(?P<id>\d+)', [
        'methods' => 'GET',
        'callback' => 'mylibrary_api_get_author',
    ]);
}
add_action('rest_api_init', 'mylibrary_register_api_routes');

// Books endpoint
function mylibrary_api_get_books()
{
    $books = get_posts(['post_type' => 'book', 'numberposts' => -1]);
    $data = [];

    foreach ($books as $book) {
        $data[] = [
            'id' => $book->ID,
            'title' => $book->post_title,
            'isbn' => get_post_meta($book->ID, '_isbn', true),
            'year' => get_post_meta($book->ID, '_publish_year', true),
            'author_id' => get_post_meta($book->ID, '_author_id', true),
        ];
    }

    return $data;
}

// Author endpoint
function mylibrary_api_get_author($request)
{
    $id = $request['id'];
    $author = get_post($id);

    if (!$author || $author->post_type !== 'author') {
        return new WP_Error('no_author', 'Invalid author ID', ['status' => 404]);
    }

    $email = get_post_meta($id, '_author_email', true);
    $books = get_posts([
        'post_type' => 'book',
        'meta_key' => '_author_id',
        'meta_value' => $id,
        'numberposts' => -1
    ]);

    $book_data = [];
    foreach ($books as $book) {
        $book_data[] = [
            'id' => $book->ID,
            'title' => $book->post_title,
            'isbn' => get_post_meta($book->ID, '_isbn', true),
            'year' => get_post_meta($book->ID, '_publish_year', true),
        ];
    }

    return [
        'id' => $id,
        'name' => $author->post_title,
        'email' => $email,
        'books' => $book_data,
    ];
}
