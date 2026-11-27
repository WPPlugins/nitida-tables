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
		);
	}
}
