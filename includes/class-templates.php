<?php
/**
 * Starter templates for new tables.
 *
 * @package NitidaTables
 */

namespace NitidaTables;

defined( 'ABSPATH' ) || exit;

/**
 * Registry of table templates. Add-ons can add or change templates with the
 * `nitida_tables_templates` filter.
 *
 * A template is an array with: key, title, description, category (slug), rows (2D array, header row first),
 * options (table options as the Store understands them), and optionally `pro` (bool, shows a Pro badge on
 * templates that an add-on registers) and `features` (opaque array that the add-on applies after the table is
 * created). Every template in the list can be used: this plugin has no locked templates.
 */
final class Templates {

	/** @return array<string,string> Category slug => label. */
	public static function categories() {
		return array(
			'pricing' => __( 'Pricing', 'nitida-tables' ),
			'content' => __( 'Content', 'nitida-tables' ),
			'people'  => __( 'People', 'nitida-tables' ),
			'time'    => __( 'Time', 'nitida-tables' ),
			'products' => __( 'Products', 'nitida-tables' ),
			'data'    => __( 'Data', 'nitida-tables' ),
		);
	}

	/**
	 * All templates, keyed by template key.
	 *
	 * @return array<string,array>
	 */
	public static function all() {
		$list = apply_filters( 'nitida_tables_templates', self::builtin() );
		$out  = array();
		foreach ( (array) $list as $t ) {
			$t = self::normalize( $t );
			if ( $t ) { $out[ $t['key'] ] = $t; }
		}
		return $out;
	}

	/** @return array|null Template or null when unknown. */
	public static function get( $key ) {
		$all = self::all();
		$key = is_string( $key ) ? $key : '';
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	/** Fills defaults and drops broken entries (a filter may return anything). */
	private static function normalize( $t ) {
		if ( ! is_array( $t ) || empty( $t['key'] ) || ! is_string( $t['key'] ) || empty( $t['title'] ) || empty( $t['rows'] ) || ! is_array( $t['rows'] ) ) { return null; }
		$rows = array();
		foreach ( $t['rows'] as $r ) { $rows[] = array_values( array_map( 'strval', (array) $r ) ); }
		$cols = count( $rows[0] );
		if ( ! $cols ) { return null; }
		foreach ( $rows as &$r ) { $r = array_slice( array_pad( $r, $cols, '' ), 0, $cols ); }
		unset( $r );
		return array(
			'key'         => preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $t['key'] ) ),
			'title'       => (string) $t['title'],
			'description' => isset( $t['description'] ) ? (string) $t['description'] : '',
			'category'    => isset( $t['category'] ) ? (string) $t['category'] : 'content',
			'rows'        => $rows,
			'options'     => isset( $t['options'] ) && is_array( $t['options'] ) ? $t['options'] : array(),
			'pro'         => ! empty( $t['pro'] ),
			'features'    => isset( $t['features'] ) && is_array( $t['features'] ) ? $t['features'] : array(),
		);
	}

	/**
	 * The built-in templates.
	 *
	 * @return array[]
	 */
	public static function builtin() {
		$mail = static function ( $addr ) { return '<a href="mailto:' . $addr . '">' . $addr . '</a>'; };
		$lnk  = static function ( $url, $label ) { return '<a href="' . $url . '">' . $label . '</a>'; };

		return array(
			array(
				'key'         => 'pricing-plans',
				'title'       => __( 'Pricing plans', 'nitida-tables' ),
				'description' => __( 'Plans side by side with price and a short feature list.', 'nitida-tables' ),
				'category'    => 'pricing',
				'rows'        => array(
					array( __( 'Plan', 'nitida-tables' ), __( 'Price per month', 'nitida-tables' ), __( 'Users', 'nitida-tables' ), __( 'Storage', 'nitida-tables' ), __( 'Support', 'nitida-tables' ) ),
					array( __( 'Starter', 'nitida-tables' ), '$9', '1', '10 GB', __( 'Email', 'nitida-tables' ) ),
					array( __( 'Team', 'nitida-tables' ), '$29', '10', '100 GB', __( 'Email and chat', 'nitida-tables' ) ),
					array( __( 'Business', 'nitida-tables' ), '$79', '50', '1 TB', __( 'Priority', 'nitida-tables' ) ),
				),
				'options'     => array( 'table_head' => 1, 'highlight' => 0, 'sortable' => 0, 'search_min' => 0, 'column_types' => array( 'text', 'text', 'number', 'text', 'text' ) ),
			),
			array(
				'key'         => 'release-history',
				'title'       => __( 'Release history', 'nitida-tables' ),
				'description' => __( 'Versions with dates and a Latest badge on the newest one.', 'nitida-tables' ),
				'category'    => 'content',
				'rows'        => array(
					array( __( 'Version', 'nitida-tables' ), __( 'Date', 'nitida-tables' ), __( 'What changed', 'nitida-tables' ) ),
					array( '2.4.0', '2026-10-12', __( 'New dashboard and faster exports', 'nitida-tables' ) ),
					array( '2.3.1', '2026-08-30', __( 'Fixed a sorting problem on mobile', 'nitida-tables' ) ),
					array( '2.3.0', '2026-07-04', __( 'Added dark mode', 'nitida-tables' ) ),
					array( '2.2.0', '2026-05-18', __( 'Import from CSV files', 'nitida-tables' ) ),
				),
				'options'     => array( 'table_head' => 1, 'highlight' => 1, 'highlight_label' => __( 'Latest', 'nitida-tables' ), 'sortable' => 1, 'search_min' => 0, 'column_types' => array( 'text', 'date', 'text' ) ),
			),
			array(
				'key'         => 'product-specs',
				'title'       => __( 'Product specs', 'nitida-tables' ),
				'description' => __( 'A clean two column list of features and values.', 'nitida-tables' ),
				'category'    => 'content',
				'rows'        => array(
					array( __( 'Feature', 'nitida-tables' ), __( 'Specification', 'nitida-tables' ) ),
					array( __( 'Dimensions', 'nitida-tables' ), '24 x 16 x 3 cm' ),
					array( __( 'Weight', 'nitida-tables' ), '620 g' ),
					array( __( 'Battery', 'nitida-tables' ), __( 'Up to 12 hours', 'nitida-tables' ) ),
					array( __( 'Connectivity', 'nitida-tables' ), 'Wi-Fi 6, Bluetooth 5.3' ),
					array( __( 'Warranty', 'nitida-tables' ), __( '2 years', 'nitida-tables' ) ),
				),
				'options'     => array( 'table_head' => 1, 'sortable' => 0, 'search_min' => 0, 'column_types' => array( 'key', 'text' ) ),
			),
			array(
				'key'         => 'team-contacts',
				'title'       => __( 'Team and contacts', 'nitida-tables' ),
				'description' => __( 'Names, roles and clickable email addresses.', 'nitida-tables' ),
				'category'    => 'people',
				'rows'        => array(
					array( __( 'Name', 'nitida-tables' ), __( 'Role', 'nitida-tables' ), __( 'Email', 'nitida-tables' ), __( 'Phone', 'nitida-tables' ) ),
					array( 'Ada Moreno', __( 'Founder', 'nitida-tables' ), $mail( 'ada@example.com' ), '+1 555 0101' ),
					array( 'Lena Fischer', __( 'Design lead', 'nitida-tables' ), $mail( 'lena@example.com' ), '+1 555 0102' ),
					array( 'Omar Haddad', __( 'Engineering', 'nitida-tables' ), $mail( 'omar@example.com' ), '+1 555 0103' ),
					array( 'Mia Tanaka', __( 'Support', 'nitida-tables' ), $mail( 'mia@example.com' ), '+1 555 0104' ),
				),
				'options'     => array( 'table_head' => 1, 'sortable' => 1, 'search_min' => 8, 'column_types' => array( 'text', 'text', 'link', 'text' ) ),
			),
			array(
				'key'         => 'event-schedule',
				'title'       => __( 'Event schedule', 'nitida-tables' ),
				'description' => __( 'A day program with times, sessions and speakers.', 'nitida-tables' ),
				'category'    => 'time',
				'rows'        => array(
					array( __( 'Time', 'nitida-tables' ), __( 'Session', 'nitida-tables' ), __( 'Speaker', 'nitida-tables' ), __( 'Room', 'nitida-tables' ) ),
					array( '09:00', __( 'Welcome and coffee', 'nitida-tables' ), '-', __( 'Lobby', 'nitida-tables' ) ),
					array( '09:30', __( 'Opening keynote', 'nitida-tables' ), 'Ada Moreno', __( 'Main hall', 'nitida-tables' ) ),
					array( '11:00', __( 'Workshop: first steps', 'nitida-tables' ), 'Lena Fischer', __( 'Room B', 'nitida-tables' ) ),
					array( '12:30', __( 'Lunch', 'nitida-tables' ), '-', __( 'Garden', 'nitida-tables' ) ),
					array( '14:00', __( 'Panel discussion', 'nitida-tables' ), 'Omar Haddad', __( 'Main hall', 'nitida-tables' ) ),
				),
				'options'     => array( 'table_head' => 1, 'sortable' => 0, 'search_min' => 0, 'column_types' => array( 'text', 'text', 'text', 'text' ) ),
			),
			array(
				'key'         => 'opening-hours',
				'title'       => __( 'Opening hours', 'nitida-tables' ),
				'description' => __( 'Days of the week with opening and closing times.', 'nitida-tables' ),
				'category'    => 'time',
				'rows'        => array(
					array( __( 'Day', 'nitida-tables' ), __( 'Opens', 'nitida-tables' ), __( 'Closes', 'nitida-tables' ) ),
					array( __( 'Monday to Friday', 'nitida-tables' ), '08:00', '18:00' ),
					array( __( 'Saturday', 'nitida-tables' ), '09:00', '14:00' ),
					array( __( 'Sunday', 'nitida-tables' ), __( 'Closed', 'nitida-tables' ), __( 'Closed', 'nitida-tables' ) ),
				),
				'options'     => array( 'table_head' => 1, 'sortable' => 0, 'search_min' => 0, 'column_types' => array( 'key', 'text', 'text' ) ),
			),
			array(
				'key'         => 'faq',
				'title'       => __( 'FAQ', 'nitida-tables' ),
				'description' => __( 'Common questions and short answers, searchable.', 'nitida-tables' ),
				'category'    => 'content',
				'rows'        => array(
					array( __( 'Question', 'nitida-tables' ), __( 'Answer', 'nitida-tables' ) ),
					array( __( 'How long does delivery take?', 'nitida-tables' ), __( 'Most orders arrive within 3 to 5 working days.', 'nitida-tables' ) ),
					array( __( 'Can I return an item?', 'nitida-tables' ), __( 'Yes, within 30 days if it is unused and in its original packaging.', 'nitida-tables' ) ),
					array( __( 'Which payment methods do you accept?', 'nitida-tables' ), __( 'Credit cards, PayPal and bank transfer.', 'nitida-tables' ) ),
					array( __( 'Do you ship internationally?', 'nitida-tables' ), __( 'Yes, to more than 40 countries.', 'nitida-tables' ) ),
					array( __( 'How do I contact support?', 'nitida-tables' ), __( 'Write to support@example.com and we reply within one working day.', 'nitida-tables' ) ),
					array( __( 'Can I change my order?', 'nitida-tables' ), __( 'Yes, as long as it has not been shipped yet.', 'nitida-tables' ) ),
				),
				'options'     => array( 'table_head' => 1, 'sortable' => 0, 'search_min' => 5, 'column_types' => array( 'key', 'text' ) ),
			),
			array(
				'key'         => 'simple-comparison',
				'title'       => __( 'Compare two options', 'nitida-tables' ),
				'description' => __( 'Option A and option B side by side, one line per criterion.', 'nitida-tables' ),
				'category'    => 'pricing',
				'rows'        => array(
					array( __( 'Criterion', 'nitida-tables' ), __( 'Option A', 'nitida-tables' ), __( 'Option B', 'nitida-tables' ) ),
					array( __( 'Price', 'nitida-tables' ), '$49', '$69' ),
					array( __( 'Setup time', 'nitida-tables' ), __( '1 day', 'nitida-tables' ), __( '1 hour', 'nitida-tables' ) ),
					array( __( 'Support', 'nitida-tables' ), __( 'Email', 'nitida-tables' ), __( 'Email and phone', 'nitida-tables' ) ),
					array( __( 'Contract', 'nitida-tables' ), __( '12 months', 'nitida-tables' ), __( 'Monthly', 'nitida-tables' ) ),
					array( __( 'Best for', 'nitida-tables' ), __( 'Small teams', 'nitida-tables' ), __( 'Growing companies', 'nitida-tables' ) ),
				),
				'options'     => array( 'table_head' => 1, 'sortable' => 0, 'search_min' => 0, 'column_types' => array( 'key', 'text', 'text' ) ),
			),
			array(
				'key'         => 'project-status',
				'title'       => __( 'Project status', 'nitida-tables' ),
				'description' => __( 'A roadmap with owners, status words and due dates.', 'nitida-tables' ),
				'category'    => 'data',
				'rows'        => array(
					array( __( 'Task', 'nitida-tables' ), __( 'Owner', 'nitida-tables' ), __( 'Status', 'nitida-tables' ), __( 'Due', 'nitida-tables' ) ),
					array( __( 'Website redesign', 'nitida-tables' ), 'Lena Fischer', __( 'In progress', 'nitida-tables' ), '2026-12-15' ),
					array( __( 'Mobile app beta', 'nitida-tables' ), 'Omar Haddad', __( 'Planned', 'nitida-tables' ), '2027-02-01' ),
					array( __( 'Billing migration', 'nitida-tables' ), 'Ada Moreno', __( 'Done', 'nitida-tables' ), '2026-10-30' ),
					array( __( 'Help center update', 'nitida-tables' ), 'Mia Tanaka', __( 'At risk', 'nitida-tables' ), '2026-11-28' ),
					array( __( 'Customer survey', 'nitida-tables' ), 'Mia Tanaka', __( 'Done', 'nitida-tables' ), '2026-09-12' ),
				),
				'options'     => array( 'table_head' => 1, 'sortable' => 1, 'search_min' => 0, 'column_types' => array( 'text', 'text', 'text', 'date' ) ),
			),
			array(
				'key'         => 'class-timetable',
				'title'       => __( 'Class timetable', 'nitida-tables' ),
				'description' => __( 'A weekly timetable with days, times, classes and rooms.', 'nitida-tables' ),
				'category'    => 'time',
				'rows'        => array(
					array( __( 'Day', 'nitida-tables' ), __( 'Time', 'nitida-tables' ), __( 'Class', 'nitida-tables' ), __( 'Teacher', 'nitida-tables' ), __( 'Room', 'nitida-tables' ) ),
					array( __( 'Monday', 'nitida-tables' ), '09:00', __( 'Mathematics', 'nitida-tables' ), 'Ms. Moreno', '101' ),
					array( __( 'Monday', 'nitida-tables' ), '11:00', __( 'English', 'nitida-tables' ), 'Mr. Fischer', '204' ),
					array( __( 'Tuesday', 'nitida-tables' ), '09:00', __( 'Biology', 'nitida-tables' ), 'Ms. Tanaka', __( 'Lab 1', 'nitida-tables' ) ),
					array( __( 'Wednesday', 'nitida-tables' ), '10:00', __( 'History', 'nitida-tables' ), 'Mr. Haddad', '103' ),
					array( __( 'Thursday', 'nitida-tables' ), '13:00', __( 'Art', 'nitida-tables' ), 'Ms. Moreno', __( 'Studio', 'nitida-tables' ) ),
					array( __( 'Friday', 'nitida-tables' ), '09:00', __( 'Physical education', 'nitida-tables' ), 'Mr. Fischer', __( 'Gym', 'nitida-tables' ) ),
				),
				'options'     => array( 'table_head' => 1, 'sortable' => 0, 'search_min' => 0, 'column_types' => array( 'key', 'text', 'text', 'text', 'text' ) ),
			),
			array(
				'key'         => 'league-standings',
				'title'       => __( 'League standings', 'nitida-tables' ),
				'description' => __( 'A sports table with played, won, drawn, lost and points. Leader highlighted.', 'nitida-tables' ),
				'category'    => 'data',
				'rows'        => array(
					array( __( 'Team', 'nitida-tables' ), __( 'Played', 'nitida-tables' ), __( 'Won', 'nitida-tables' ), __( 'Drawn', 'nitida-tables' ), __( 'Lost', 'nitida-tables' ), __( 'Points', 'nitida-tables' ) ),
					array( 'Riverside FC', '10', '8', '1', '1', '25' ),
					array( 'Northgate United', '10', '7', '2', '1', '23' ),
					array( 'Harbor City', '10', '5', '3', '2', '18' ),
					array( 'Lakeside Rovers', '10', '3', '2', '5', '11' ),
					array( 'Hillcrest Town', '10', '1', '1', '8', '4' ),
				),
				'options'     => array( 'table_head' => 1, 'highlight' => 1, 'highlight_label' => '', 'sortable' => 1, 'search_min' => 0, 'column_types' => array( 'text', 'number', 'number', 'number', 'number', 'number' ) ),
			),
			array(
				'key'         => 'restaurant-menu',
				'title'       => __( 'Restaurant menu', 'nitida-tables' ),
				'description' => __( 'Dishes with a short description and a price.', 'nitida-tables' ),
				'category'    => 'pricing',
				'rows'        => array(
					array( __( 'Dish', 'nitida-tables' ), __( 'Description', 'nitida-tables' ), __( 'Price', 'nitida-tables' ) ),
					array( __( 'Tomato soup', 'nitida-tables' ), __( 'Roasted tomatoes, basil and fresh bread', 'nitida-tables' ), '$7' ),
					array( __( 'Garden salad', 'nitida-tables' ), __( 'Seasonal greens, seeds and lemon dressing', 'nitida-tables' ), '$9' ),
					array( __( 'Mushroom risotto', 'nitida-tables' ), __( 'Creamy rice with wild mushrooms', 'nitida-tables' ), '$16' ),
					array( __( 'Grilled salmon', 'nitida-tables' ), __( 'With potatoes and green beans', 'nitida-tables' ), '$21' ),
					array( __( 'Chocolate cake', 'nitida-tables' ), __( 'Warm cake with vanilla ice cream', 'nitida-tables' ), '$8' ),
				),
				'options'     => array( 'table_head' => 1, 'sortable' => 0, 'search_min' => 0, 'column_types' => array( 'key', 'text', 'text' ) ),
			),
			array(
				'key'         => 'shipping-rates',
				'title'       => __( 'Shipping rates', 'nitida-tables' ),
				'description' => __( 'Delivery cost and time by region.', 'nitida-tables' ),
				'category'    => 'pricing',
				'rows'        => array(
					array( __( 'Region', 'nitida-tables' ), __( 'Standard', 'nitida-tables' ), __( 'Express', 'nitida-tables' ), __( 'Delivery time', 'nitida-tables' ) ),
					array( __( 'Domestic', 'nitida-tables' ), '$4.90', '$12.00', __( '2 to 4 days', 'nitida-tables' ) ),
					array( __( 'Europe', 'nitida-tables' ), '$9.50', '$24.00', __( '4 to 7 days', 'nitida-tables' ) ),
					array( __( 'North America', 'nitida-tables' ), '$14.00', '$32.00', __( '5 to 9 days', 'nitida-tables' ) ),
					array( __( 'Rest of the world', 'nitida-tables' ), '$19.00', '$45.00', __( '7 to 14 days', 'nitida-tables' ) ),
				),
				'options'     => array( 'table_head' => 1, 'sortable' => 0, 'search_min' => 0, 'column_types' => array( 'key', 'text', 'text', 'text' ) ),
			),
			array(
				'key'         => 'size-chart',
				'title'       => __( 'Clothing size chart', 'nitida-tables' ),
				'description' => __( 'Sizes with chest, waist and hip measurements in centimeters.', 'nitida-tables' ),
				'category'    => 'products',
				'rows'        => array(
					array( __( 'Size', 'nitida-tables' ), __( 'Chest (cm)', 'nitida-tables' ), __( 'Waist (cm)', 'nitida-tables' ), __( 'Hips (cm)', 'nitida-tables' ) ),
					array( 'XS', '82-86', '66-70', '88-92' ),
					array( 'S', '87-91', '71-75', '93-97' ),
					array( 'M', '92-96', '76-80', '98-102' ),
					array( 'L', '97-101', '81-85', '103-107' ),
					array( 'XL', '102-106', '86-90', '108-112' ),
				),
				'options'     => array( 'table_head' => 1, 'sortable' => 0, 'search_min' => 0, 'column_types' => array( 'key', 'text', 'text', 'text' ) ),
			),
			array(
				'key'         => 'unit-conversion',
				'title'       => __( 'Unit conversion', 'nitida-tables' ),
				'description' => __( 'A quick reference for common metric and imperial conversions.', 'nitida-tables' ),
				'category'    => 'data',
				'rows'        => array(
					array( __( 'From', 'nitida-tables' ), __( 'To', 'nitida-tables' ), __( 'Multiply by', 'nitida-tables' ) ),
					array( __( 'Inches', 'nitida-tables' ), __( 'Centimeters', 'nitida-tables' ), '2.54' ),
					array( __( 'Feet', 'nitida-tables' ), __( 'Meters', 'nitida-tables' ), '0.3048' ),
					array( __( 'Miles', 'nitida-tables' ), __( 'Kilometers', 'nitida-tables' ), '1.609' ),
					array( __( 'Pounds', 'nitida-tables' ), __( 'Kilograms', 'nitida-tables' ), '0.4536' ),
					array( __( 'Gallons', 'nitida-tables' ), __( 'Liters', 'nitida-tables' ), '3.785' ),
				),
				'options'     => array( 'table_head' => 1, 'sortable' => 1, 'search_min' => 0, 'column_types' => array( 'text', 'text', 'number' ) ),
			),
			array(
				'key'         => 'nutrition-facts',
				'title'       => __( 'Nutrition facts', 'nitida-tables' ),
				'description' => __( 'Amounts per serving with the share of the daily value.', 'nitida-tables' ),
				'category'    => 'products',
				'rows'        => array(
					array( __( 'Nutrient', 'nitida-tables' ), __( 'Per serving', 'nitida-tables' ), __( 'Daily value', 'nitida-tables' ) ),
					array( __( 'Energy', 'nitida-tables' ), '180 kcal', '9%' ),
					array( __( 'Fat', 'nitida-tables' ), '6 g', '8%' ),
					array( __( 'Carbohydrates', 'nitida-tables' ), '24 g', '9%' ),
					array( __( 'Sugars', 'nitida-tables' ), '5 g', '6%' ),
					array( __( 'Protein', 'nitida-tables' ), '8 g', '16%' ),
					array( __( 'Salt', 'nitida-tables' ), '0.4 g', '7%' ),
				),
				'options'     => array( 'table_head' => 1, 'sortable' => 0, 'search_min' => 0, 'column_types' => array( 'key', 'text', 'text' ) ),
			),
			array(
				'key'         => 'system-requirements',
				'title'       => __( 'System requirements', 'nitida-tables' ),
				'description' => __( 'Minimum and recommended hardware and software.', 'nitida-tables' ),
				'category'    => 'products',
				'rows'        => array(
					array( '', __( 'Minimum', 'nitida-tables' ), __( 'Recommended', 'nitida-tables' ) ),
					array( __( 'Operating system', 'nitida-tables' ), 'Windows 10, macOS 12', 'Windows 11, macOS 14' ),
					array( __( 'Processor', 'nitida-tables' ), __( 'Dual core 2.0 GHz', 'nitida-tables' ), __( 'Quad core 3.0 GHz', 'nitida-tables' ) ),
					array( __( 'Memory', 'nitida-tables' ), '4 GB', '16 GB' ),
					array( __( 'Storage', 'nitida-tables' ), __( '2 GB free space', 'nitida-tables' ), __( '10 GB SSD', 'nitida-tables' ) ),
					array( __( 'Internet', 'nitida-tables' ), __( 'Broadband connection', 'nitida-tables' ), __( 'Broadband connection', 'nitida-tables' ) ),
				),
				'options'     => array( 'table_head' => 1, 'sortable' => 0, 'search_min' => 0, 'column_types' => array( 'key', 'text', 'text' ) ),
			),
			array(
				'key'         => 'contact-directory',
				'title'       => __( 'Contact directory', 'nitida-tables' ),
				'description' => __( 'Departments with a contact person, email and phone. Searchable.', 'nitida-tables' ),
				'category'    => 'people',
				'rows'        => array(
					array( __( 'Department', 'nitida-tables' ), __( 'Contact', 'nitida-tables' ), __( 'Email', 'nitida-tables' ), __( 'Phone', 'nitida-tables' ) ),
					array( __( 'Sales', 'nitida-tables' ), 'Ada Moreno', $mail( 'sales@example.com' ), '+1 555 0201' ),
					array( __( 'Support', 'nitida-tables' ), 'Mia Tanaka', $mail( 'support@example.com' ), '+1 555 0202' ),
					array( __( 'Billing', 'nitida-tables' ), 'Omar Haddad', $mail( 'billing@example.com' ), '+1 555 0203' ),
					array( __( 'Human resources', 'nitida-tables' ), 'Lena Fischer', $mail( 'jobs@example.com' ), '+1 555 0204' ),
					array( __( 'Press', 'nitida-tables' ), 'Ada Moreno', $mail( 'press@example.com' ), '+1 555 0205' ),
				),
				'options'     => array( 'table_head' => 1, 'sortable' => 1, 'search_min' => 8, 'column_types' => array( 'text', 'text', 'link', 'text' ) ),
			),
			array(
				'key'         => 'service-price-list',
				'title'       => __( 'Service price list', 'nitida-tables' ),
				'description' => __( 'Services with how long they take and what they cost.', 'nitida-tables' ),
				'category'    => 'pricing',
				'rows'        => array(
					array( __( 'Service', 'nitida-tables' ), __( 'Duration', 'nitida-tables' ), __( 'Price', 'nitida-tables' ) ),
					array( __( 'Consultation', 'nitida-tables' ), __( '30 min', 'nitida-tables' ), '$40' ),
					array( __( 'Standard session', 'nitida-tables' ), __( '60 min', 'nitida-tables' ), '$75' ),
					array( __( 'Extended session', 'nitida-tables' ), __( '90 min', 'nitida-tables' ), '$105' ),
					array( __( 'Home visit', 'nitida-tables' ), __( '60 min', 'nitida-tables' ), '$120' ),
					array( __( 'Follow-up call', 'nitida-tables' ), __( '15 min', 'nitida-tables' ), '$20' ),
				),
				'options'     => array( 'table_head' => 1, 'sortable' => 0, 'search_min' => 0, 'column_types' => array( 'key', 'text', 'text' ) ),
			),
			array(
				'key'         => 'membership-tiers',
				'title'       => __( 'Membership tiers', 'nitida-tables' ),
				'description' => __( 'Membership levels with yearly fee, guest passes and perks.', 'nitida-tables' ),
				'category'    => 'pricing',
				'rows'        => array(
					array( __( 'Tier', 'nitida-tables' ), __( 'Per year', 'nitida-tables' ), __( 'Guest passes', 'nitida-tables' ), __( 'Perks', 'nitida-tables' ) ),
					array( __( 'Basic', 'nitida-tables' ), '$60', '0', __( 'Member newsletter', 'nitida-tables' ) ),
					array( __( 'Plus', 'nitida-tables' ), '$120', '2', __( 'Events at a lower price', 'nitida-tables' ) ),
					array( __( 'Premium', 'nitida-tables' ), '$240', '6', __( 'Priority booking and a yearly gift', 'nitida-tables' ) ),
					array( __( 'Family', 'nitida-tables' ), '$180', '4', __( 'Up to 5 members on one card', 'nitida-tables' ) ),
				),
				'options'     => array( 'table_head' => 1, 'sortable' => 0, 'search_min' => 0, 'column_types' => array( 'key', 'text', 'number', 'text' ) ),
			),
			array(
				'key'         => 'ticket-prices',
				'title'       => __( 'Ticket prices', 'nitida-tables' ),
				'description' => __( 'Ticket types with price and who they are for.', 'nitida-tables' ),
				'category'    => 'pricing',
				'rows'        => array(
					array( __( 'Ticket', 'nitida-tables' ), __( 'Price', 'nitida-tables' ), __( 'Who it is for', 'nitida-tables' ) ),
					array( __( 'Adult', 'nitida-tables' ), '$18', __( 'Ages 18 to 64', 'nitida-tables' ) ),
					array( __( 'Child', 'nitida-tables' ), '$9', __( 'Ages 4 to 17', 'nitida-tables' ) ),
					array( __( 'Senior', 'nitida-tables' ), '$14', __( 'Ages 65 and over', 'nitida-tables' ) ),
					array( __( 'Student', 'nitida-tables' ), '$12', __( 'With a valid student card', 'nitida-tables' ) ),
					array( __( 'Family', 'nitida-tables' ), '$45', __( '2 adults and up to 3 children', 'nitida-tables' ) ),
				),
				'options'     => array( 'table_head' => 1, 'sortable' => 0, 'search_min' => 0, 'column_types' => array( 'key', 'text', 'text' ) ),
			),
			array(
				'key'         => 'pros-and-cons',
				'title'       => __( 'Pros and cons', 'nitida-tables' ),
				'description' => __( 'Options with their strengths and weaknesses, one line each.', 'nitida-tables' ),
				'category'    => 'content',
				'rows'        => array(
					array( __( 'Option', 'nitida-tables' ), __( 'Pros', 'nitida-tables' ), __( 'Cons', 'nitida-tables' ) ),
					array( __( 'Option A', 'nitida-tables' ), __( 'Low price and easy setup', 'nitida-tables' ), __( 'Few extra features', 'nitida-tables' ) ),
					array( __( 'Option B', 'nitida-tables' ), __( 'Many features and good support', 'nitida-tables' ), __( 'Higher price', 'nitida-tables' ) ),
					array( __( 'Option C', 'nitida-tables' ), __( 'Works offline', 'nitida-tables' ), __( 'Takes time to learn', 'nitida-tables' ) ),
				),
				'options'     => array( 'table_head' => 1, 'sortable' => 0, 'search_min' => 0, 'column_types' => array( 'key', 'text', 'text' ) ),
			),
			array(
				'key'         => 'course-curriculum',
				'title'       => __( 'Course curriculum', 'nitida-tables' ),
				'description' => __( 'Modules with the number of lessons and the time each one takes.', 'nitida-tables' ),
				'category'    => 'content',
				'rows'        => array(
					array( __( 'Module', 'nitida-tables' ), __( 'Topic', 'nitida-tables' ), __( 'Lessons', 'nitida-tables' ), __( 'Duration', 'nitida-tables' ) ),
					array( __( 'Module 1', 'nitida-tables' ), __( 'Getting started', 'nitida-tables' ), '5', __( '1 h 20 min', 'nitida-tables' ) ),
					array( __( 'Module 2', 'nitida-tables' ), __( 'The basics', 'nitida-tables' ), '8', __( '2 h 10 min', 'nitida-tables' ) ),
					array( __( 'Module 3', 'nitida-tables' ), __( 'Hands-on project', 'nitida-tables' ), '6', __( '3 h 00 min', 'nitida-tables' ) ),
					array( __( 'Module 4', 'nitida-tables' ), __( 'Tips and next steps', 'nitida-tables' ), '4', __( '45 min', 'nitida-tables' ) ),
				),
				'options'     => array( 'table_head' => 1, 'sortable' => 0, 'search_min' => 0, 'column_types' => array( 'key', 'text', 'number', 'text' ) ),
			),
			array(
				'key'         => 'glossary',
				'title'       => __( 'Glossary', 'nitida-tables' ),
				'description' => __( 'Terms and short definitions, sorted and searchable.', 'nitida-tables' ),
				'category'    => 'content',
				'rows'        => array(
					array( __( 'Term', 'nitida-tables' ), __( 'Definition', 'nitida-tables' ) ),
					array( __( 'Backup', 'nitida-tables' ), __( 'A copy of your data kept in a safe place.', 'nitida-tables' ) ),
					array( __( 'Cache', 'nitida-tables' ), __( 'Saved data that lets a page load faster.', 'nitida-tables' ) ),
					array( __( 'Domain', 'nitida-tables' ), __( 'The address people type to reach your site.', 'nitida-tables' ) ),
					array( __( 'Hosting', 'nitida-tables' ), __( 'The service that stores your site and serves it online.', 'nitida-tables' ) ),
					array( __( 'Plugin', 'nitida-tables' ), __( 'An add-on that gives your site a new feature.', 'nitida-tables' ) ),
					array( __( 'SSL certificate', 'nitida-tables' ), __( 'A file that secures the connection to your site.', 'nitida-tables' ) ),
				),
				'options'     => array( 'table_head' => 1, 'sortable' => 1, 'search_min' => 5, 'column_types' => array( 'key', 'text' ) ),
			),
			array(
				'key'         => 'changelog',
				'title'       => __( 'Changelog by type', 'nitida-tables' ),
				'description' => __( 'Dated entries marked as added, changed or fixed.', 'nitida-tables' ),
				'category'    => 'content',
				'rows'        => array(
					array( __( 'Date', 'nitida-tables' ), __( 'Type', 'nitida-tables' ), __( 'Change', 'nitida-tables' ) ),
					array( '2026-11-20', __( 'Added', 'nitida-tables' ), __( 'Export to PDF', 'nitida-tables' ) ),
					array( '2026-11-12', __( 'Fixed', 'nitida-tables' ), __( 'Login error on older browsers', 'nitida-tables' ) ),
					array( '2026-10-29', __( 'Changed', 'nitida-tables' ), __( 'Faster search on large lists', 'nitida-tables' ) ),
					array( '2026-10-05', __( 'Added', 'nitida-tables' ), __( 'Dark mode', 'nitida-tables' ) ),
					array( '2026-09-18', __( 'Fixed', 'nitida-tables' ), __( 'Wrong totals in monthly reports', 'nitida-tables' ) ),
				),
				'options'     => array( 'table_head' => 1, 'sortable' => 1, 'search_min' => 8, 'column_types' => array( 'date', 'text', 'text' ) ),
			),
			array(
				'key'         => 'employee-directory',
				'title'       => __( 'Employee directory', 'nitida-tables' ),
				'description' => __( 'Staff with department, office and phone extension. Searchable.', 'nitida-tables' ),
				'category'    => 'people',
				'rows'        => array(
					array( __( 'Name', 'nitida-tables' ), __( 'Department', 'nitida-tables' ), __( 'Office', 'nitida-tables' ), __( 'Extension', 'nitida-tables' ) ),
					array( 'Sofia Alvarez', __( 'Finance', 'nitida-tables' ), __( 'Main office', 'nitida-tables' ), '1101' ),
					array( 'Jonas Berg', __( 'Engineering', 'nitida-tables' ), __( 'Main office', 'nitida-tables' ), '1102' ),
					array( 'Priya Nair', __( 'Marketing', 'nitida-tables' ), __( 'North branch', 'nitida-tables' ), '2101' ),
					array( 'Tom Okafor', __( 'Operations', 'nitida-tables' ), __( 'North branch', 'nitida-tables' ), '2102' ),
					array( 'Elif Demir', __( 'Human resources', 'nitida-tables' ), __( 'Main office', 'nitida-tables' ), '1103' ),
				),
				'options'     => array( 'table_head' => 1, 'sortable' => 1, 'search_min' => 8, 'column_types' => array( 'key', 'text', 'text', 'text' ) ),
			),
			array(
				'key'         => 'store-locations',
				'title'       => __( 'Store locations', 'nitida-tables' ),
				'description' => __( 'Shops with city, address, opening hours and phone.', 'nitida-tables' ),
				'category'    => 'people',
				'rows'        => array(
					array( __( 'Store', 'nitida-tables' ), __( 'City', 'nitida-tables' ), __( 'Address', 'nitida-tables' ), __( 'Hours', 'nitida-tables' ), __( 'Phone', 'nitida-tables' ) ),
					array( __( 'Central', 'nitida-tables' ), 'Springfield', __( '12 Example Street', 'nitida-tables' ), '09:00-19:00', '+1 555 0301' ),
					array( __( 'Harbor', 'nitida-tables' ), 'Riverton', __( '4 Sample Road', 'nitida-tables' ), '10:00-18:00', '+1 555 0302' ),
					array( __( 'Mall', 'nitida-tables' ), 'Lakewood', __( '88 Demo Avenue', 'nitida-tables' ), '10:00-21:00', '+1 555 0303' ),
					array( __( 'Airport', 'nitida-tables' ), 'Fairview', __( 'Terminal 2, Level 1', 'nitida-tables' ), '06:00-22:00', '+1 555 0304' ),
				),
				'options'     => array( 'table_head' => 1, 'sortable' => 1, 'search_min' => 8, 'column_types' => array( 'key', 'text', 'text', 'text', 'text' ) ),
			),
			array(
				'key'         => 'match-fixtures',
				'title'       => __( 'Match fixtures and results', 'nitida-tables' ),
				'description' => __( 'Upcoming games and final scores, by date.', 'nitida-tables' ),
				'category'    => 'time',
				'rows'        => array(
					array( __( 'Date', 'nitida-tables' ), __( 'Home', 'nitida-tables' ), __( 'Away', 'nitida-tables' ), __( 'Result', 'nitida-tables' ) ),
					array( '2026-11-14', 'Riverside FC', 'Harbor City', '2 - 1' ),
					array( '2026-11-14', 'Northgate United', 'Hillcrest Town', '3 - 0' ),
					array( '2026-11-21', 'Lakeside Rovers', 'Riverside FC', '1 - 1' ),
					array( '2026-11-28', 'Harbor City', 'Northgate United', '15:00' ),
					array( '2026-12-05', 'Hillcrest Town', 'Lakeside Rovers', '15:00' ),
				),
				'options'     => array( 'table_head' => 1, 'sortable' => 1, 'search_min' => 0, 'column_types' => array( 'date', 'text', 'text', 'text' ) ),
			),
			array(
				'key'         => 'transit-timetable',
				'title'       => __( 'Transit timetable', 'nitida-tables' ),
				'description' => __( 'Departures with line, destination and platform.', 'nitida-tables' ),
				'category'    => 'time',
				'rows'        => array(
					array( __( 'Departs', 'nitida-tables' ), __( 'Line', 'nitida-tables' ), __( 'To', 'nitida-tables' ), __( 'Platform', 'nitida-tables' ) ),
					array( '07:05', '12', __( 'Central Station', 'nitida-tables' ), '1' ),
					array( '07:20', '4', __( 'Harbor', 'nitida-tables' ), '3' ),
					array( '07:35', '12', __( 'Central Station', 'nitida-tables' ), '1' ),
					array( '07:50', '9', __( 'Airport', 'nitida-tables' ), '2' ),
					array( '08:05', '4', __( 'Harbor', 'nitida-tables' ), '3' ),
				),
				'options'     => array( 'table_head' => 1, 'sortable' => 0, 'search_min' => 0, 'column_types' => array( 'key', 'text', 'text', 'text' ) ),
			),
			array(
				'key'         => 'holiday-calendar',
				'title'       => __( 'Holiday and closure calendar', 'nitida-tables' ),
				'description' => __( 'Dates when the office or shop is closed, with a short note.', 'nitida-tables' ),
				'category'    => 'time',
				'rows'        => array(
					array( __( 'Date', 'nitida-tables' ), __( 'Occasion', 'nitida-tables' ), __( 'Status', 'nitida-tables' ) ),
					array( '2026-12-24', __( 'Christmas Eve', 'nitida-tables' ), __( 'Closes at 13:00', 'nitida-tables' ) ),
					array( '2026-12-25', __( 'Christmas Day', 'nitida-tables' ), __( 'Closed', 'nitida-tables' ) ),
					array( '2026-12-31', __( 'New Year\'s Eve', 'nitida-tables' ), __( 'Closes at 15:00', 'nitida-tables' ) ),
					array( '2027-01-01', __( 'New Year\'s Day', 'nitida-tables' ), __( 'Closed', 'nitida-tables' ) ),
					array( '2027-04-05', __( 'Spring break', 'nitida-tables' ), __( 'Open 10:00-14:00', 'nitida-tables' ) ),
				),
				'options'     => array( 'table_head' => 1, 'sortable' => 1, 'search_min' => 0, 'column_types' => array( 'date', 'text', 'text' ) ),
			),
			array(
				'key'         => 'top-picks',
				'title'       => __( 'Product comparison and top picks', 'nitida-tables' ),
				'description' => __( 'Recommended products with who they suit, a key spec, price and link.', 'nitida-tables' ),
				'category'    => 'products',
				'rows'        => array(
					array( __( 'Product', 'nitida-tables' ), __( 'Best for', 'nitida-tables' ), __( 'Key spec', 'nitida-tables' ), __( 'Price', 'nitida-tables' ), __( 'Link', 'nitida-tables' ) ),
					array( __( 'Model One', 'nitida-tables' ), __( 'Best overall', 'nitida-tables' ), __( '12 h battery', 'nitida-tables' ), '$199', $lnk( 'https://example.com/model-one', __( 'View', 'nitida-tables' ) ) ),
					array( __( 'Model Lite', 'nitida-tables' ), __( 'Best budget', 'nitida-tables' ), __( '8 h battery', 'nitida-tables' ), '$99', $lnk( 'https://example.com/model-lite', __( 'View', 'nitida-tables' ) ) ),
					array( __( 'Model Pro', 'nitida-tables' ), __( 'Best for pros', 'nitida-tables' ), __( '20 h battery', 'nitida-tables' ), '$349', $lnk( 'https://example.com/model-pro', __( 'View', 'nitida-tables' ) ) ),
					array( __( 'Model Mini', 'nitida-tables' ), __( 'Best for travel', 'nitida-tables' ), __( '320 g', 'nitida-tables' ), '$149', $lnk( 'https://example.com/model-mini', __( 'View', 'nitida-tables' ) ) ),
				),
				'options'     => array( 'table_head' => 1, 'highlight' => 1, 'highlight_label' => __( 'Top pick', 'nitida-tables' ), 'sortable' => 0, 'search_min' => 0, 'column_types' => array( 'key', 'text', 'text', 'text', 'link' ) ),
			),
			array(
				'key'         => 'property-listings',
				'title'       => __( 'Property listings', 'nitida-tables' ),
				'description' => __( 'Homes for sale or rent with area, bedrooms, size and price.', 'nitida-tables' ),
				'category'    => 'products',
				'rows'        => array(
					array( __( 'Property', 'nitida-tables' ), __( 'Area', 'nitida-tables' ), __( 'Bedrooms', 'nitida-tables' ), __( 'Size (m2)', 'nitida-tables' ), __( 'Price', 'nitida-tables' ) ),
					array( __( 'City apartment', 'nitida-tables' ), __( 'Downtown', 'nitida-tables' ), '2', '68', '$240,000' ),
					array( __( 'Family house', 'nitida-tables' ), __( 'Greenfield', 'nitida-tables' ), '4', '140', '$410,000' ),
					array( __( 'Studio', 'nitida-tables' ), __( 'Old town', 'nitida-tables' ), '1', '35', '$135,000' ),
					array( __( 'Townhouse', 'nitida-tables' ), __( 'Riverside', 'nitida-tables' ), '3', '110', '$325,000' ),
					array( __( 'Garden flat', 'nitida-tables' ), __( 'Hillcrest', 'nitida-tables' ), '2', '82', '$275,000' ),
				),
				'options'     => array( 'table_head' => 1, 'sortable' => 1, 'search_min' => 8, 'column_types' => array( 'key', 'text', 'number', 'number', 'text' ) ),
			),
			array(
				'key'         => 'review-scores',
				'title'       => __( 'Review scores', 'nitida-tables' ),
				'description' => __( 'Scores out of 10 for several criteria. The best score is highlighted.', 'nitida-tables' ),
				'category'    => 'data',
				'rows'        => array(
					array( __( 'Item', 'nitida-tables' ), __( 'Design', 'nitida-tables' ), __( 'Value', 'nitida-tables' ), __( 'Support', 'nitida-tables' ), __( 'Overall', 'nitida-tables' ) ),
					array( __( 'Model One', 'nitida-tables' ), '9.0', '8.5', '8.0', '8.5' ),
					array( __( 'Model Pro', 'nitida-tables' ), '9.5', '7.0', '9.0', '8.5' ),
					array( __( 'Model Lite', 'nitida-tables' ), '7.5', '9.5', '7.0', '8.0' ),
					array( __( 'Model Mini', 'nitida-tables' ), '8.0', '8.0', '7.5', '7.8' ),
				),
				'options'     => array( 'table_head' => 1, 'highlight' => 0, 'sortable' => 1, 'search_min' => 0, 'column_types' => array( 'key', 'number', 'number', 'number', 'number' ) ),
			),
			array(
				'key'         => 'exchange-rates',
				'title'       => __( 'Exchange rates (sample)', 'nitida-tables' ),
				'description' => __( 'Sample currency rates against one base currency. Replace them with your own numbers.', 'nitida-tables' ),
				'category'    => 'data',
				'rows'        => array(
					array( __( 'Currency', 'nitida-tables' ), __( 'Code', 'nitida-tables' ), __( '1 USD equals', 'nitida-tables' ), __( 'Updated', 'nitida-tables' ) ),
					array( __( 'Euro', 'nitida-tables' ), 'EUR', '0.90', '2026-11-01' ),
					array( __( 'British pound', 'nitida-tables' ), 'GBP', '0.78', '2026-11-01' ),
					array( __( 'Japanese yen', 'nitida-tables' ), 'JPY', '150.00', '2026-11-01' ),
					array( __( 'Canadian dollar', 'nitida-tables' ), 'CAD', '1.35', '2026-11-01' ),
					array( __( 'Swiss franc', 'nitida-tables' ), 'CHF', '0.88', '2026-11-01' ),
				),
				'options'     => array( 'table_head' => 1, 'sortable' => 1, 'search_min' => 0, 'column_types' => array( 'key', 'text', 'number', 'date' ) ),
			),
		);
	}
}
