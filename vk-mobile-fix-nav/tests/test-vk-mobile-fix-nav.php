<?php
/**
 * モバイル固定ナビのクリックイベント欄の権限のテスト
 *
 * @package vektor-inc/vektor-wp-libraries
 */

// テスト対象のクラスを読み込む.
require_once __DIR__ . '/../package/class-vk-mobile-fix-nav.php';

/**
 * Vk_Mobile_Fix_Nav::vk_mobil_fix_nav_customize_register() / Vk_Mobile_Fix_Nav::vk_mobil_fix_nav_html() のテスト
 */
class VkMobileFixNavTest extends WP_UnitTestCase {

	/**
	 * 退避した $wp_customize
	 *
	 * @var mixed
	 */
	private $original_wp_customize;

	/**
	 * 退避した $_SERVER
	 *
	 * @var array
	 */
	private $original_server;

	/**
	 * グローバルを退避する
	 */
	public function set_up() {
		parent::set_up();
		// カスタマイザーのクラスは通常 customize_register のときに読み込まれるため、先に読み込んでおく.
		require_once ABSPATH . WPINC . '/class-wp-customize-manager.php';
		require_once ABSPATH . WPINC . '/class-wp-customize-setting.php';
		require_once ABSPATH . WPINC . '/class-wp-customize-control.php';
		global $wp_customize;
		$this->original_wp_customize = $wp_customize;
		$this->original_server       = $_SERVER;
	}

	/**
	 * グローバル・フィルター・保存値を元に戻す
	 */
	public function tear_down() {
		global $wp_customize;
		remove_filter( 'map_meta_cap', array( $this, 'deny_unfiltered_html' ), 10 );
		remove_filter( 'map_meta_cap', array( $this, 'allow_unfiltered_html' ), 10 );
		// 静的に保持された多次元設定の値がテスト間で残らないようにする.
		WP_Customize_Setting::reset_aggregated_multidimensionals();
		delete_option( 'vk_mobil_fix_nav_options' );
		wp_set_current_user( 0 );
		$wp_customize = $this->original_wp_customize;
		$_SERVER      = $this->original_server;
		parent::tear_down();
	}

	/**
	 * HTML の投稿権限（unfiltered_html）を持たない状態にする map_meta_cap フィルター
	 *
	 * DISALLOW_UNFILTERED_HTML 定数はプロセス全体に効いてしまうため、フィルターで再現する。
	 *
	 * @param string[] $caps 必要な権限の配列.
	 * @param string   $cap  判定する権限名.
	 * @return string[] unfiltered_html のときは do_not_allow に差し替えた配列。それ以外は渡された配列。
	 */
	public function deny_unfiltered_html( $caps, $cap ) {
		if ( 'unfiltered_html' === $cap ) {
			return array( 'do_not_allow' );
		}
		return $caps;
	}

	/**
	 * HTML の投稿権限（unfiltered_html）を持つ状態にする map_meta_cap フィルター
	 *
	 * 管理者でも、マルチサイトでスーパー管理者でないときや、DISALLOW_UNFILTERED_HTML が定義されているときは、この権限を持てない。
	 * どの環境でも「権限あり」の条件を作れるように、フィルターで持つ状態にする。exist は、ログイン中のユーザーなら誰でも持つ権限。
	 *
	 * @param string[] $caps 必要な権限の配列.
	 * @param string   $cap  判定する権限名.
	 * @return string[] unfiltered_html のときは exist に差し替えた配列。それ以外は渡された配列。
	 */
	public function allow_unfiltered_html( $caps, $cap ) {
		if ( 'unfiltered_html' === $cap ) {
			return array( 'exist' );
		}
		return $caps;
	}

	/**
	 * カスタマイザーの欄の表示判定と保存のテスト
	 *
	 * 設定・コントロールの登録（vk_mobil_fix_nav_customize_register）を通し、保存と描画判定の結果を確かめる。
	 */
	public function test_vk_mobil_fix_nav_customize_register() {
		global $wp_customize;

		// コントロールのクラスは customize_register の中で定義されるため、未定義のときだけ先に呼ぶ.
		if ( ! class_exists( 'MobileNav_Custom_Html', false ) ) {
			vkmn_customize_register_add_control();
		}

		$admin_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$nav      = new Vk_Mobile_Fix_Nav();

		// 保存前から DB にある値（既存ユーザーの設定済みの状態）.
		$existing_options = array(
			'hidden'       => false,
			'link_text_1'  => 'HOME',
			'event_1'      => "gtag('event','old');",
			'event_2'      => "gtag('event','keep');",
			'link_blank_1' => true,
		);

		// テストの配列.
		$test_cases = array(
			array(
				'test_condition_name' => '管理者（HTML の投稿権限あり）は event_1・event_4 と link_text_1 を保存でき、欄も表示される',
				'conditions'          => array(
					'unfiltered_html'  => true,
					'existing_options' => $existing_options,
					'post_values'      => array(
						'event_1'     => "gtag('event','new');",
						'event_4'     => "gtag('event','four');",
						'link_text_1' => 'TOP',
					),
				),
				'expected'            => array(
					'options'                   => array(
						'hidden'       => false,
						'link_text_1'  => 'TOP',
						'event_1'      => "gtag('event','new');",
						'event_2'      => "gtag('event','keep');",
						'event_4'      => "gtag('event','four');",
						'link_blank_1' => true,
					),
					'event_control_visible'     => true,
					'link_text_control_visible' => true,
				),
			),
			array(
				'test_condition_name' => '管理者（HTML の投稿権限あり）は event_1 を空にして消すこともできる',
				'conditions'          => array(
					'unfiltered_html'  => true,
					'existing_options' => $existing_options,
					'post_values'      => array(
						'event_1' => '',
					),
				),
				'expected'            => array(
					'options'                   => array(
						'hidden'       => false,
						'link_text_1'  => 'HOME',
						'event_1'      => '',
						'event_2'      => "gtag('event','keep');",
						'link_blank_1' => true,
					),
					'event_control_visible'     => true,
					'link_text_control_visible' => true,
				),
			),
			array(
				'test_condition_name' => 'HTML の投稿権限なしでは event_1・event_4 は既存のまま変わらず、同時に送った link_text_1 は更新され、欄は表示されない',
				'conditions'          => array(
					'unfiltered_html'  => false,
					'existing_options' => $existing_options,
					'post_values'      => array(
						'event_1'     => "gtag('event','new');",
						'event_4'     => "gtag('event','four');",
						'link_text_1' => 'TOP',
					),
				),
				'expected'            => array(
					'options'                   => array(
						'hidden'       => false,
						'link_text_1'  => 'TOP',
						'event_1'      => "gtag('event','old');",
						'event_2'      => "gtag('event','keep');",
						'link_blank_1' => true,
					),
					'event_control_visible'     => false,
					'link_text_control_visible' => true,
				),
			),
			array(
				'test_condition_name' => 'HTML の投稿権限なしでは event_1 を空にしても既存の値は消えない',
				'conditions'          => array(
					'unfiltered_html'  => false,
					'existing_options' => $existing_options,
					'post_values'      => array(
						'event_1'     => '',
						'link_text_1' => 'TOP',
					),
				),
				'expected'            => array(
					'options'                   => array(
						'hidden'       => false,
						'link_text_1'  => 'TOP',
						'event_1'      => "gtag('event','old');",
						'event_2'      => "gtag('event','keep');",
						'link_blank_1' => true,
					),
					'event_control_visible'     => false,
					'link_text_control_visible' => true,
				),
			),
			array(
				'test_condition_name' => 'HTML の投稿権限なしで event_1 が未設定のときは、event_1 を送っても保存されない',
				'conditions'          => array(
					'unfiltered_html'  => false,
					'existing_options' => array(
						'hidden'      => false,
						'link_text_1' => 'HOME',
					),
					'post_values'      => array(
						'event_1'     => "gtag('event','new');",
						'link_text_1' => 'TOP',
					),
				),
				'expected'            => array(
					'options'                   => array(
						'hidden'      => false,
						'link_text_1' => 'TOP',
					),
					'event_control_visible'     => false,
					'link_text_control_visible' => true,
				),
			),
		);

		foreach ( $test_cases as $case ) {
			$conditions = $case['conditions'];

			// 前のケースの静的な値と保存値を捨て、このケースの既存値を DB に入れる（設定の登録より前に行う）.
			WP_Customize_Setting::reset_aggregated_multidimensionals();
			update_option( 'vk_mobil_fix_nav_options', $conditions['existing_options'] );

			// 権限の状態を作る.
			wp_set_current_user( $admin_id );
			remove_filter( 'map_meta_cap', array( $this, 'deny_unfiltered_html' ), 10 );
			remove_filter( 'map_meta_cap', array( $this, 'allow_unfiltered_html' ), 10 );
			if ( $conditions['unfiltered_html'] ) {
				add_filter( 'map_meta_cap', array( $this, 'allow_unfiltered_html' ), 10, 2 );
			} else {
				add_filter( 'map_meta_cap', array( $this, 'deny_unfiltered_html' ), 10, 2 );
			}

			// 登録処理を通す.
			$wp_customize = new WP_Customize_Manager();
			$nav->vk_mobil_fix_nav_customize_register( $wp_customize );

			// 送信された値をセットして、設定ごとに保存する.
			foreach ( $conditions['post_values'] as $key => $value ) {
				$wp_customize->set_post_value( 'vk_mobil_fix_nav_options[' . $key . ']', $value );
			}
			foreach ( array_keys( $conditions['post_values'] ) as $key ) {
				$wp_customize->get_setting( 'vk_mobil_fix_nav_options[' . $key . ']' )->save();
			}

			// 保存後の値.
			$this->assertEquals( $case['expected']['options'], get_option( 'vk_mobil_fix_nav_options' ), $case['test_condition_name'] . '（保存値）' );

			// クリックイベント欄の描画判定（4 つのボタンすべて）.
			for ( $i = 1; $i <= 4; $i++ ) {
				$this->assertSame(
					$case['expected']['event_control_visible'],
					$wp_customize->get_control( 'event_' . $i )->check_capabilities(),
					$case['test_condition_name'] . '（event_' . $i . ' の欄の表示）'
				);
			}

			// ほかの欄（リンクテキスト）は権限に関係なく表示される.
			$this->assertSame(
				$case['expected']['link_text_control_visible'],
				$wp_customize->get_control( 'link_text_1' )->check_capabilities(),
				$case['test_condition_name'] . '（link_text_1 の欄の表示）'
			);
		}
	}

	/**
	 * 公開画面（訪問者）の出力のテスト
	 *
	 * 保存済みのクリックイベントが、権限のない訪問者に対しても出力され続けることを確かめる。
	 */
	public function test_vk_mobil_fix_nav_html() {
		// テストの配列.
		$test_cases = array(
			array(
				'test_condition_name' => 'PC の訪問者に、保存済みの event_N が onmousedown として出る',
				'conditions'          => array(
					'user_agent' => '',
					'options'    => array(
						'hidden'      => false,
						'link_text_1' => 'HOME',
						'event_1'     => "gtag('event','one');",
						'link_text_2' => 'MAP',
						'event_2'     => "gtag('event','two');",
					),
				),
				'expected'            => array(
					'contains'     => array(
						" onmousedown=\"gtag(&#039;event&#039;,&#039;one&#039;);\"",
						" onmousedown=\"gtag(&#039;event&#039;,&#039;two&#039;);\"",
					),
					'not_contains' => array(
						'ontouchstart',
					),
				),
			),
			array(
				'test_condition_name' => 'モバイルの訪問者に、保存済みの event_N が ontouchstart として出る',
				'conditions'          => array(
					'user_agent' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Mobile/15E148 Safari/604.1',
					'options'    => array(
						'hidden'      => false,
						'link_text_1' => 'HOME',
						'event_1'     => "gtag('event','one');",
					),
				),
				'expected'            => array(
					'contains'     => array(
						" ontouchstart=\"gtag(&#039;event&#039;,&#039;one&#039;);\"",
					),
					'not_contains' => array(
						'onmousedown',
					),
				),
			),
			array(
				'test_condition_name' => 'event_N が空のボタンにはイベント属性が出ない',
				'conditions'          => array(
					'user_agent' => '',
					'options'    => array(
						'hidden'      => false,
						'link_text_1' => 'HOME',
						'event_1'     => '',
						'link_text_2' => 'MAP',
						'event_2'     => "gtag('event','two');",
					),
				),
				'expected'            => array(
					'contains'     => array(
						" onmousedown=\"gtag(&#039;event&#039;,&#039;two&#039;);\"",
					),
					'not_contains' => array(
						'ontouchstart',
					),
					'counts'       => array(
						// event_1 が空なので、onmousedown が出るのは event_2 の 1 か所だけ（空の onmousedown="" が出ていれば 2 になる）.
						'onmousedown=' => 1,
					),
				),
			),
			array(
				'test_condition_name' => 'PC のイベント属性で引用符と山括弧がエスケープされる',
				'conditions'          => array(
					'user_agent' => '',
					'options'    => array(
						'hidden'      => false,
						'link_text_1' => 'HOME',
						'event_1'     => 'x" onclick="alert(1)',
						'link_text_2' => 'MAP',
						'event_2'     => 'a<b>&c',
					),
				),
				'expected'            => array(
					'contains'     => array(
						' onmousedown="x&quot; onclick=&quot;alert(1)"',
						' onmousedown="a&lt;b&gt;&amp;c"',
					),
					'not_contains' => array(
						'x" onclick="alert(1)',
						'a<b>&c',
						'ontouchstart',
					),
				),
			),
			array(
				'test_condition_name' => 'モバイル のイベント属性で引用符と山括弧がエスケープされる',
				'conditions'          => array(
					'user_agent' => 'Mobile',
					'options'    => array(
						'hidden'      => false,
						'link_text_1' => 'HOME',
						'event_1'     => 'x" onclick="alert(1)',
						'link_text_2' => 'MAP',
						'event_2'     => 'a<b>&c',
					),
				),
				'expected'            => array(
					'contains'     => array(
						' ontouchstart="x&quot; onclick=&quot;alert(1)"',
						' ontouchstart="a&lt;b&gt;&amp;c"',
					),
					'not_contains' => array(
						'x" onclick="alert(1)',
						'a<b>&c',
						'onmousedown',
					),
				),
			),
		);

		foreach ( $test_cases as $case ) {
			$conditions = $case['conditions'];

			// 訪問者（ログインなし）として、保存済みの設定を持たせる.
			wp_set_current_user( 0 );
			update_option( 'vk_mobil_fix_nav_options', $conditions['options'] );
			$_SERVER['HTTP_USER_AGENT'] = $conditions['user_agent'];
			unset( $_SERVER['HTTP_SEC_CH_UA_MOBILE'] );
			$this->go_to( home_url( '/' ) );

			// 出力を取得する.
			ob_start();
			Vk_Mobile_Fix_Nav::vk_mobil_fix_nav_html();
			$html = ob_get_clean();

			foreach ( $case['expected']['contains'] as $needle ) {
				$this->assertStringContainsString( $needle, $html, $case['test_condition_name'] . '（含む）' );
			}
			foreach ( $case['expected']['not_contains'] as $needle ) {
				$this->assertStringNotContainsString( $needle, $html, $case['test_condition_name'] . '（含まない）' );
			}
			if ( isset( $case['expected']['counts'] ) ) {
				foreach ( $case['expected']['counts'] as $needle => $count ) {
					$this->assertSame( $count, substr_count( $html, $needle ), $case['test_condition_name'] . '（' . $needle . ' の出現回数）' );
				}
			}
		}
	}
}
