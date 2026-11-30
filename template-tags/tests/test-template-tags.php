<?php
/**
 * Class TemplateTagsTest
 *
 * @package Vk_All_In_One_Expansion_Unit
 */
 /*
 cd /app
 bash setup-phpunit.sh
 source ~/.bashrc
 cd $(wp plugin path --dir vk-all-in-one-expansion-unit)
 phpunit
 */


class TemplateTagsTest extends WP_UnitTestCase {

	/**
	 * テストの中で書き換えるグローバルな状態の、テスト開始時（set_up() 時点）の値。
	 *
	 * @var array
	 */
	private $saved_globals = array();

	/**
	 * テストの中で書き換えるグローバルな状態（URL のクエリ・リクエスト URI・現在の利用者・画面の状態・
	 * 表示中の投稿・メインクエリ）を退避する。
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();
		$this->saved_globals = array(
			'get'            => $_GET, // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- テスト後に元へ戻すための退避で、フォームの値は処理しない。
			'request_uri'    => isset( $_SERVER['REQUEST_URI'] ) ? $_SERVER['REQUEST_URI'] : null, // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- テスト後に元へ戻すための退避で、値は処理しない。
			'user_id'        => get_current_user_id(),
			'current_screen' => isset( $GLOBALS['current_screen'] ) ? $GLOBALS['current_screen'] : null,
			'typenow'        => isset( $GLOBALS['typenow'] ) ? $GLOBALS['typenow'] : null,
			'taxnow'         => isset( $GLOBALS['taxnow'] ) ? $GLOBALS['taxnow'] : null,
			'post'           => isset( $GLOBALS['post'] ) ? $GLOBALS['post'] : null,
			'wp_query'       => isset( $GLOBALS['wp_query'] ) ? $GLOBALS['wp_query'] : null,
		);
	}

	/**
	 * テストの中で書き換えたグローバルな状態を、set_up() で退避した値に戻す（テストが途中で失敗しても、次のテストへ持ち越さない）。
	 *
	 * @return void
	 */
	public function tear_down() {
		$_GET = $this->saved_globals['get'];
		if ( null === $this->saved_globals['request_uri'] ) {
			unset( $_SERVER['REQUEST_URI'] );
		} else {
			$_SERVER['REQUEST_URI'] = $this->saved_globals['request_uri'];
		}
		wp_set_current_user( $this->saved_globals['user_id'] );
		$GLOBALS['current_screen'] = $this->saved_globals['current_screen'];
		$GLOBALS['typenow']        = $this->saved_globals['typenow'];
		$GLOBALS['taxnow']         = $this->saved_globals['taxnow'];
		$GLOBALS['post']           = $this->saved_globals['post'];
		$GLOBALS['wp_query']       = $this->saved_globals['wp_query'];
		parent::tear_down();
	}

	function test_vk_the_post_type_check_list_saved_array_convert() {

		$tests = array(
			array(
				'option'  => array(
					'post' => true,
					'info' => '',
				),
				'correct' => array( 'post' ),
			),
			array(
				'option'  => array(
					'post' => true,
					'info' => true,
				),
				'correct' => array( 'post', 'info' ),
			),
			array(
				'option'  => array(
					'post' => 'true',
					'info' => true,
				),
				'correct' => array( 'post', 'info' ),
			),
		);

		print PHP_EOL;
		print '------------------------------------' . PHP_EOL;
		print 'test_vk_the_post_type_check_list_saved_array_convert' . PHP_EOL;
		print '------------------------------------' . PHP_EOL;
		foreach ( $tests as $key => $test_value ) {
			update_option( 'vkExUnit_Ads', $test_value['option'] );

			$return = vk_the_post_type_check_list_saved_array_convert( $test_value['option'] );

			// PHPunit
			$this->assertEquals( $test_value['correct'], $return );
			print PHP_EOL;
			// 帰り値が配列だから print してもエラーになるだけなのでコメントアウト
			// print 'return    :' . $return. PHP_EOL;
			// print 'correct   :' . $test_value['correct'] . PHP_EOL;
		}
	}


	/**
	 * vk_get_post_type() のテスト。
	 *
	 * - $_SERVER['REQUEST_URI'] が未設定（WP-CLI / cron 実行時など）でも、
	 *   strpos() へ null が渡って PHP の警告（E_WARNING / E_DEPRECATED）が
	 *   発生しないこと。
	 * - メインクエリの post_type が配列で指定された場合（pre_get_posts で
	 *   array( 'event', 'page' ) のように set された場合など、ExUnit#1375）に、
	 *   後続処理が文字列前提のため "Array to string conversion" 警告が
	 *   出ないよう、先頭要素へ正規化されること。
	 * - 管理画面の URL の post_type / post に配列が付いた場合に、配列が
	 *   sanitize_key() へ渡らず（WordPress 5.8 以前 + PHP 8.0 以上では
	 *   TypeError になる）、指定が無いときと同じ結果になること。
	 *   文字列で付いた通常の URL では、返る投稿タイプが変わらないこと。
	 * - 管理画面かどうかは WordPress の画面の状態（set_current_screen() で設定）で
	 *   判定し、URL のパス（サブディレクトリ設置を含む）には左右されないこと。
	 *   管理画面の非同期処理（admin-ajax）も管理画面として扱うこと。
	 * - URL の post が正の整数として読める値のときだけ投稿を引くこと。
	 * - URL の post から投稿タイプを補うのは、現在の利用者がその投稿を閲覧できる
	 *   場合だけで、閲覧できない場合は投稿タイプが確定しないときと同じ false になること。
	 * - 取得の優先順（表示中の投稿 → URL の post_type → URL の post）と、
	 *   管理画面ではスラッグだけ・公開側では表示名とアーカイブの URL も返す形が変わらないこと。
	 *
	 * を、同じ前提（画面の状態・現在の利用者・$_SERVER['REQUEST_URI'] の状態・
	 * $_GET の状態・$wp_query->query_vars['post_type'] の状態）をセットにした
	 * 条件配列でまとめて確認する。
	 * テストの中で書き換えたグローバルな状態は tear_down() で元に戻す。
	 */
	function test_vk_get_post_type() {

		global $wp_query, $post;

		// 権限の異なる利用者を用意する（未ログインは 0）
		$user_ids = array(
			''              => 0,
			'administrator' => self::factory()->user->create( array( 'role' => 'administrator' ) ),
			'author'        => self::factory()->user->create( array( 'role' => 'author' ) ),
			'subscriber'    => self::factory()->user->create( array( 'role' => 'subscriber' ) ),
		);

		// 配列を absint() に通すと 1 になるため、ID 1 の投稿を拾わないことを確かめられるよう、ID 1 の固定ページを用意
		if ( get_post( 1 ) ) {
			wp_update_post(
				array(
					'ID'        => 1,
					'post_type' => 'page',
				)
			);
		} else {
			wp_insert_post(
				array(
					'import_id'   => 1,
					'post_type'   => 'page',
					'post_status' => 'publish',
					'post_title'  => 'ID 1 の固定ページ',
				)
			);
		}
		$this->assertSame( 'page', get_post_type( 1 ), 'テストの前提: ID 1 の投稿が固定ページとして存在すること' );

		// 管理画面の URL の post に付ける、通常の投稿（投稿タイプ post）を作成。
		// ID 1 の用意より後に作ること（先に作ると、この投稿の ID が 1 になる環境で固定ページに書き換わる）。
		$normal_post_id = self::factory()->post->create( array( 'post_type' => 'post' ) );

		// 閲覧権限の確認用に、投稿者が書いた非公開の固定ページと下書きの投稿を作成
		$private_page_id = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'private',
				'post_author' => $user_ids['author'],
			)
		);
		$draft_post_id   = self::factory()->post->create(
			array(
				'post_type'   => 'post',
				'post_status' => 'draft',
				'post_author' => $user_ids['author'],
			)
		);

		// 存在しない投稿 ID を用意する（作成してすぐ完全に削除する）
		$deleted_post_id = self::factory()->post->create( array( 'post_type' => 'post' ) );
		wp_delete_post( $deleted_post_id, true );

		$tests = array(
			array(
				'test_condition_name' => 'REQUEST_URI が通常のURL文字列、post_type が単一の文字列の場合 => 警告なく slug が post で取得できる',
				'conditions'          => array(
					'screen'              => 'front',
					'user_role'           => '',
					'request_uri'         => '/',
					'unset_request_uri'   => false,
					'post_type_query_var' => 'post',
				),
				'expected_slug'       => 'post',
				'expected_keys'       => array( 'slug', 'name', 'url' ),
			),
			array(
				'test_condition_name' => 'REQUEST_URI が空文字の場合 => 警告なく slug が post で取得できる',
				'conditions'          => array(
					'screen'              => 'front',
					'user_role'           => '',
					'request_uri'         => '',
					'unset_request_uri'   => false,
					'post_type_query_var' => 'post',
				),
				'expected_slug'       => 'post',
				'expected_keys'       => array( 'slug', 'name', 'url' ),
			),
			array(
				'test_condition_name' => 'REQUEST_URI が未設定（isset() が false）の場合 => 警告なく slug が post で取得できる',
				'conditions'          => array(
					'screen'              => 'front',
					'user_role'           => '',
					'request_uri'         => '',
					'unset_request_uri'   => true,
					'post_type_query_var' => 'post',
				),
				'expected_slug'       => 'post',
				'expected_keys'       => array( 'slug', 'name', 'url' ),
			),
			array(
				'test_condition_name' => 'メインクエリの post_type が複数指定の配列の場合 => 配列の先頭要素が文字列として取得できる',
				'conditions'          => array(
					'screen'              => 'front',
					'user_role'           => '',
					'request_uri'         => '/',
					'unset_request_uri'   => false,
					'post_type_query_var' => array( 'event', 'page' ),
				),
				'expected_slug'       => 'event',
				// event は登録されていない投稿タイプのため、表示名（name）は入らない
				'expected_keys'       => array( 'slug', 'url' ),
			),
			array(
				// post_type_query_var が空配列は PHP では falsy なため、外側の
				// isset( ... ) && $wp_query->query_vars['post_type'] の判定を通らず、
				// else 側（post_type クエリ無しの扱い）へ落ちて 'post' にフォールバックする。
				// is_array() 判定内の reset() は、この経路（空配列）では実行されない
				// （真値を持つ配列が渡された場合にのみ到達する分岐）。
				'test_condition_name' => 'メインクエリの post_type が空配列の場合 => 空配列は falsy なので判定を通らず post にフォールバックする',
				'conditions'          => array(
					'screen'              => 'front',
					'user_role'           => '',
					'request_uri'         => '/',
					'unset_request_uri'   => false,
					'post_type_query_var' => array(),
				),
				'expected_slug'       => 'post',
				'expected_keys'       => array( 'slug', 'name', 'url' ),
			),
			array(
				'test_condition_name' => '管理画面で URL の post_type が文字列の場合 => その投稿タイプが取得できる',
				'conditions'          => array(
					'screen'              => 'edit-post',
					'user_role'           => 'administrator',
					'request_uri'         => '/wp-admin/edit.php',
					'unset_request_uri'   => false,
					'post_type_query_var' => '',
					'get'                 => array( 'post_type' => 'page' ),
				),
				'expected_slug'       => 'page',
				'expected_keys'       => array( 'slug' ),
			),
			array(
				'test_condition_name' => '管理画面で URL の post_type が大文字や記号を含む文字列の場合 => キーに使える文字だけの小文字で取得できる',
				'conditions'          => array(
					'screen'              => 'edit-post',
					'user_role'           => 'administrator',
					'request_uri'         => '/wp-admin/edit.php',
					'unset_request_uri'   => false,
					'post_type_query_var' => '',
					'get'                 => array( 'post_type' => 'My_Type-1<b>' ),
				),
				'expected_slug'       => 'my_type-1b',
				'expected_keys'       => array( 'slug' ),
			),
			array(
				'test_condition_name' => '管理画面で URL の post_type（文字列）と post の両方がある場合 => post_type の値が優先して取得できる',
				'conditions'          => array(
					'screen'              => 'page',
					'user_role'           => 'administrator',
					'request_uri'         => '/wp-admin/post-new.php',
					'unset_request_uri'   => false,
					'post_type_query_var' => '',
					'get'                 => array(
						'post_type' => 'page',
						'post'      => (string) $normal_post_id,
					),
				),
				'expected_slug'       => 'page',
				'expected_keys'       => array( 'slug' ),
			),
			array(
				'test_condition_name' => '管理画面で URL に post（文字列の投稿 ID）だけがある場合 => その投稿の投稿タイプが取得できる',
				'conditions'          => array(
					'screen'              => 'post',
					'user_role'           => 'administrator',
					'request_uri'         => '/wp-admin/post.php',
					'unset_request_uri'   => false,
					'post_type_query_var' => '',
					'get'                 => array( 'post' => (string) $normal_post_id ),
				),
				'expected_slug'       => 'post',
				'expected_keys'       => array( 'slug' ),
			),
			array(
				'test_condition_name' => '管理画面で他のコードが $_GET の post に整数の投稿 ID を入れている場合 => その投稿の投稿タイプが取得できる',
				'conditions'          => array(
					'screen'              => 'post',
					'user_role'           => 'administrator',
					'request_uri'         => '/wp-admin/post.php',
					'unset_request_uri'   => false,
					'post_type_query_var' => '',
					'get'                 => array( 'post' => $normal_post_id ),
				),
				'expected_slug'       => 'post',
				'expected_keys'       => array( 'slug' ),
			),
			array(
				'test_condition_name' => '管理画面で URL に post_type も post も無い場合 => 投稿タイプは取得できず false のまま',
				'conditions'          => array(
					'screen'              => 'dashboard',
					'user_role'           => 'administrator',
					'request_uri'         => '/wp-admin/index.php',
					'unset_request_uri'   => false,
					'post_type_query_var' => '',
					'get'                 => array(),
				),
				'expected_slug'       => false,
				'expected_keys'       => array( 'slug' ),
			),
			array(
				'test_condition_name' => '管理画面で URL の post_type が配列の場合 => sanitize_key() に渡さず、post_type の指定が無いときと同じ false',
				'conditions'          => array(
					'screen'              => 'edit-post',
					'user_role'           => 'administrator',
					'request_uri'         => '/wp-admin/edit.php',
					'unset_request_uri'   => false,
					'post_type_query_var' => '',
					'get'                 => array( 'post_type' => array( 'post' ) ),
				),
				'expected_slug'       => false,
				'expected_keys'       => array( 'slug' ),
			),
			array(
				'test_condition_name' => '管理画面で URL の post_type が配列で post（文字列の投稿 ID）もある場合 => post_type の指定が無いときと同じく post の投稿タイプが取得できる',
				'conditions'          => array(
					'screen'              => 'post',
					'user_role'           => 'administrator',
					'request_uri'         => '/wp-admin/post.php',
					'unset_request_uri'   => false,
					'post_type_query_var' => '',
					'get'                 => array(
						'post_type' => array( 'page' ),
						'post'      => (string) $normal_post_id,
					),
				),
				'expected_slug'       => 'post',
				'expected_keys'       => array( 'slug' ),
			),
			array(
				'test_condition_name' => '管理画面で URL の post が配列の場合 => ID 1 の投稿を拾わず、post の指定が無いときと同じ false',
				'conditions'          => array(
					'screen'              => 'post',
					'user_role'           => 'administrator',
					'request_uri'         => '/wp-admin/post.php',
					'unset_request_uri'   => false,
					'post_type_query_var' => '',
					'get'                 => array( 'post' => array( (string) $normal_post_id ) ),
				),
				'expected_slug'       => false,
				'expected_keys'       => array( 'slug' ),
			),
			array(
				'test_condition_name' => '公開側の URL のクエリ文字列に wp-admin を含む場合 => 管理画面扱いにせず、メインクエリの post_type（post）で取得できる',
				'conditions'          => array(
					'screen'              => 'front',
					'user_role'           => '',
					'request_uri'         => '/?s=wp-admin',
					'unset_request_uri'   => false,
					'post_type_query_var' => 'post',
					'get'                 => array( 'post_type' => 'page' ),
				),
				'expected_slug'       => 'post',
				'expected_keys'       => array( 'slug', 'name', 'url' ),
			),
			array(
				'test_condition_name' => '公開側の URL のパスに wp-admin を含む別名のスラッグがある場合 => 管理画面扱いにせず、メインクエリの post_type（post）で取得できる',
				'conditions'          => array(
					'screen'              => 'front',
					'user_role'           => '',
					'request_uri'         => '/wp-admin-guide/',
					'unset_request_uri'   => false,
					'post_type_query_var' => 'post',
					'get'                 => array( 'post_type' => 'page' ),
				),
				'expected_slug'       => 'post',
				'expected_keys'       => array( 'slug', 'name', 'url' ),
			),
			array(
				'test_condition_name' => 'サブディレクトリ設置の管理画面で URL にクエリ文字列がある場合 => 管理画面として post の投稿タイプが取得できる',
				'conditions'          => array(
					'screen'              => 'post',
					'user_role'           => 'administrator',
					'request_uri'         => '/sub/wp-admin/post.php?post=1',
					'unset_request_uri'   => false,
					'post_type_query_var' => '',
					'get'                 => array( 'post' => (string) $normal_post_id ),
				),
				'expected_slug'       => 'post',
				'expected_keys'       => array( 'slug' ),
			),
			array(
				'test_condition_name' => '管理画面で URL の post が数字以外を含む文字列の場合 => 投稿 ID に化けさせず、post の指定が無いときと同じ false',
				'conditions'          => array(
					'screen'              => 'post',
					'user_role'           => 'administrator',
					'request_uri'         => '/wp-admin/post.php',
					'unset_request_uri'   => false,
					'post_type_query_var' => '',
					'get'                 => array( 'post' => $normal_post_id . 'abc' ),
				),
				'expected_slug'       => false,
				'expected_keys'       => array( 'slug' ),
			),
			array(
				'test_condition_name' => '管理画面で URL の post が負の数の文字列の場合 => 絶対値の投稿を拾わず、post の指定が無いときと同じ false',
				'conditions'          => array(
					'screen'              => 'post',
					'user_role'           => 'administrator',
					'request_uri'         => '/wp-admin/post.php',
					'unset_request_uri'   => false,
					'post_type_query_var' => '',
					'get'                 => array( 'post' => '-' . $normal_post_id ),
				),
				'expected_slug'       => false,
				'expected_keys'       => array( 'slug' ),
			),
			array(
				'test_condition_name' => '管理画面で URL の post が小数の文字列の場合 => 整数部の投稿を拾わず、post の指定が無いときと同じ false',
				'conditions'          => array(
					'screen'              => 'post',
					'user_role'           => 'administrator',
					'request_uri'         => '/wp-admin/post.php',
					'unset_request_uri'   => false,
					'post_type_query_var' => '',
					'get'                 => array( 'post' => '1.5' ),
				),
				'expected_slug'       => false,
				'expected_keys'       => array( 'slug' ),
			),
			array(
				'test_condition_name' => 'サブディレクトリ設置で画面が公開側の場合 => URL のパスによらず公開側として扱い、メインクエリの post_type（post）で取得できる',
				'conditions'          => array(
					'screen'              => 'front',
					'user_role'           => '',
					'request_uri'         => '/sub/wp-admin/post.php',
					'unset_request_uri'   => false,
					'post_type_query_var' => 'post',
					'get'                 => array( 'post_type' => 'page' ),
				),
				'expected_slug'       => 'post',
				'expected_keys'       => array( 'slug', 'name', 'url' ),
			),
			array(
				'test_condition_name' => '画面が管理画面の場合 => URL のパスによらず管理画面として扱い、post の投稿タイプが取得できる',
				'conditions'          => array(
					'screen'              => 'post',
					'user_role'           => 'administrator',
					'request_uri'         => '/',
					'unset_request_uri'   => false,
					'post_type_query_var' => '',
					'get'                 => array( 'post' => (string) $normal_post_id ),
				),
				'expected_slug'       => 'post',
				'expected_keys'       => array( 'slug' ),
			),
			array(
				'test_condition_name' => '管理画面で表示中の投稿（$post）と URL の post の両方がある場合 => 表示中の投稿の投稿タイプが優先して取得できる',
				'conditions'          => array(
					'screen'              => 'page',
					'user_role'           => 'administrator',
					'request_uri'         => '/wp-admin/post.php',
					'unset_request_uri'   => false,
					'post_type_query_var' => '',
					'get'                 => array( 'post' => (string) $normal_post_id ),
					'global_post'         => 1,
				),
				'expected_slug'       => 'page',
				'expected_keys'       => array( 'slug' ),
			),
			array(
				'test_condition_name' => '管理画面で管理者が URL の post に非公開の固定ページを指定した場合 => 閲覧できるので page が取得できる',
				'conditions'          => array(
					'screen'              => 'page',
					'user_role'           => 'administrator',
					'request_uri'         => '/wp-admin/post.php',
					'unset_request_uri'   => false,
					'post_type_query_var' => '',
					'get'                 => array( 'post' => (string) $private_page_id ),
				),
				'expected_slug'       => 'page',
				'expected_keys'       => array( 'slug' ),
			),
			array(
				'test_condition_name' => '管理画面で投稿者が URL の post に自分の下書きを指定した場合 => 閲覧できるので post が取得できる',
				'conditions'          => array(
					'screen'              => 'post',
					'user_role'           => 'author',
					'request_uri'         => '/wp-admin/post.php',
					'unset_request_uri'   => false,
					'post_type_query_var' => '',
					'get'                 => array( 'post' => (string) $draft_post_id ),
				),
				'expected_slug'       => 'post',
				'expected_keys'       => array( 'slug' ),
			),
			array(
				'test_condition_name' => '管理画面で購読者が URL の post に公開済みの投稿を指定した場合 => 閲覧できるので post が取得できる',
				'conditions'          => array(
					'screen'              => 'post',
					'user_role'           => 'subscriber',
					'request_uri'         => '/wp-admin/post.php',
					'unset_request_uri'   => false,
					'post_type_query_var' => '',
					'get'                 => array( 'post' => (string) $normal_post_id ),
				),
				'expected_slug'       => 'post',
				'expected_keys'       => array( 'slug' ),
			),
			array(
				'test_condition_name' => '管理画面で購読者が URL の post に他人の非公開の固定ページを指定した場合 => 閲覧権限が無いので、投稿タイプが確定しないときと同じ false',
				'conditions'          => array(
					'screen'              => 'page',
					'user_role'           => 'subscriber',
					'request_uri'         => '/wp-admin/post.php',
					'unset_request_uri'   => false,
					'post_type_query_var' => '',
					'get'                 => array( 'post' => (string) $private_page_id ),
				),
				'expected_slug'       => false,
				'expected_keys'       => array( 'slug' ),
			),
			array(
				'test_condition_name' => '管理画面で購読者が URL の post に他人の下書きを指定した場合 => 閲覧権限が無いので、投稿タイプが確定しないときと同じ false',
				'conditions'          => array(
					'screen'              => 'post',
					'user_role'           => 'subscriber',
					'request_uri'         => '/wp-admin/post.php',
					'unset_request_uri'   => false,
					'post_type_query_var' => '',
					'get'                 => array( 'post' => (string) $draft_post_id ),
				),
				'expected_slug'       => false,
				'expected_keys'       => array( 'slug' ),
			),
			array(
				'test_condition_name' => '管理画面で購読者の URL に閲覧権限の無い post と post_type の両方がある場合 => 優先順どおり post_type の値が取得できる',
				'conditions'          => array(
					'screen'              => 'edit-post',
					'user_role'           => 'subscriber',
					'request_uri'         => '/wp-admin/edit.php',
					'unset_request_uri'   => false,
					'post_type_query_var' => '',
					'get'                 => array(
						'post_type' => 'post',
						'post'      => (string) $private_page_id,
					),
				),
				'expected_slug'       => 'post',
				'expected_keys'       => array( 'slug' ),
			),
			array(
				'test_condition_name' => '管理画面で URL の post が存在しない投稿 ID の場合 => 投稿タイプが確定しないときと同じ false',
				'conditions'          => array(
					'screen'              => 'post',
					'user_role'           => 'administrator',
					'request_uri'         => '/wp-admin/post.php',
					'unset_request_uri'   => false,
					'post_type_query_var' => '',
					'get'                 => array( 'post' => (string) $deleted_post_id ),
				),
				'expected_slug'       => false,
				'expected_keys'       => array( 'slug' ),
			),
			array(
				'test_condition_name' => '管理画面の非同期処理（admin-ajax）で管理者が URL の post に非公開の固定ページを指定した場合 => 管理画面として扱い、page が取得できる',
				'conditions'          => array(
					'screen'              => 'ajax',
					'doing_ajax'          => true,
					'user_role'           => 'administrator',
					'request_uri'         => '/wp-admin/admin-ajax.php',
					'unset_request_uri'   => false,
					'post_type_query_var' => '',
					'get'                 => array( 'post' => (string) $private_page_id ),
				),
				'expected_slug'       => 'page',
				'expected_keys'       => array( 'slug' ),
			),
			array(
				'test_condition_name' => '管理画面の非同期処理（admin-ajax）で購読者が URL の post に他人の非公開の固定ページを指定した場合 => 閲覧権限が無いので false',
				'conditions'          => array(
					'screen'              => 'ajax',
					'doing_ajax'          => true,
					'user_role'           => 'subscriber',
					'request_uri'         => '/wp-admin/admin-ajax.php',
					'unset_request_uri'   => false,
					'post_type_query_var' => '',
					'get'                 => array( 'post' => (string) $private_page_id ),
				),
				'expected_slug'       => false,
				'expected_keys'       => array( 'slug' ),
			),
			array(
				'test_condition_name' => '管理画面の非同期処理（admin-ajax）で未ログインの利用者が URL の post に非公開の固定ページを指定した場合 => 閲覧権限が無いので false',
				'conditions'          => array(
					'screen'              => 'ajax',
					'doing_ajax'          => true,
					'user_role'           => '',
					'request_uri'         => '/wp-admin/admin-ajax.php',
					'unset_request_uri'   => false,
					'post_type_query_var' => '',
					'get'                 => array( 'post' => (string) $private_page_id ),
				),
				'expected_slug'       => false,
				'expected_keys'       => array( 'slug' ),
			),
			array(
				// WordPress 標準の閲覧権限（read_post）では、公開済みの投稿でも、未ログインの利用者は閲覧権限（read）を持たない扱いになる
				'test_condition_name' => 'サブディレクトリ設置の管理画面の非同期処理（admin-ajax）で未ログインの利用者が URL の post に公開済みの投稿を指定した場合 => WordPress 標準の閲覧権限の判定どおり false',
				'conditions'          => array(
					'screen'              => 'ajax',
					'doing_ajax'          => true,
					'user_role'           => '',
					'request_uri'         => '/sub/wp-admin/admin-ajax.php',
					'unset_request_uri'   => false,
					'post_type_query_var' => '',
					'get'                 => array( 'post' => (string) $normal_post_id ),
				),
				'expected_slug'       => false,
				'expected_keys'       => array( 'slug' ),
			),
		);

		print PHP_EOL;
		print '------------------------------------' . PHP_EOL;
		print 'test_vk_get_post_type' . PHP_EOL;
		print '------------------------------------' . PHP_EOL;

		// sanitize_key() に文字列以外が渡された回数を観測する（最新の WordPress は本体が配列を空文字にするため、返り値だけでは渡ったかどうかを見分けられない）
		$non_string_sanitize_key_args = array();
		/**
		 * 文字列以外が sanitize_key() に渡されたら記録する。
		 *
		 * @param string $sanitized_key sanitize_key() が整えた後の値。
		 * @param mixed  $raw_key       sanitize_key() に渡された元の値。
		 * @return string 整えた後の値をそのまま返す。
		 */
		$sanitize_key_observer = function ( $sanitized_key, $raw_key ) use ( &$non_string_sanitize_key_args ) {
			if ( ! is_string( $raw_key ) ) {
				$non_string_sanitize_key_args[] = $raw_key;
			}
			return $sanitized_key;
		};
		add_filter( 'sanitize_key', $sanitize_key_observer, 10, 2 );

		try {
			foreach ( $tests as $test_value ) {
				$conditions = $test_value['conditions'];

				// 画面の状態を条件どおりに設定する（管理画面かどうかは、この画面の状態で決まる）
				set_current_screen( $conditions['screen'] );

				// 管理画面の非同期処理（admin-ajax）の条件では、WordPress 本体のテストと同じく非同期処理中として扱わせる
				if ( ! empty( $conditions['doing_ajax'] ) ) {
					add_filter( 'wp_doing_ajax', '__return_true' );
				}

				// 現在の利用者を条件どおりに切り替える
				wp_set_current_user( $user_ids[ $conditions['user_role'] ] );

				if ( $conditions['unset_request_uri'] ) {
					unset( $_SERVER['REQUEST_URI'] );
				} else {
					$_SERVER['REQUEST_URI'] = $conditions['request_uri'];
				}

				// URL のクエリ（$_GET）を条件どおりに設定する。指定が無いケースは空にする
				$_GET = isset( $conditions['get'] ) ? $conditions['get'] : array();

				// 表示中の投稿（$post）は条件で指定したときだけ設定する。指定が無いケースは、URL の指定やメインクエリの post_type だけで判定させたいので空にする
				$post                              = isset( $conditions['global_post'] ) ? get_post( $conditions['global_post'] ) : null;
				$wp_query                          = new WP_Query();
				$wp_query->query_vars['post_type'] = $conditions['post_type_query_var'];

				// PHP の警告・非推奨通知が発生したかどうかを検知するための一時的なエラーハンドラ
				$caught_warnings              = array();
				$non_string_sanitize_key_args = array();
				set_error_handler(
					function ( $errno, $errstr ) use ( &$caught_warnings ) {
						$caught_warnings[] = $errstr;
						return true;
					},
					E_WARNING | E_DEPRECATED | E_NOTICE
				);

				try {
					$post_type = vk_get_post_type();
				} finally {
					restore_error_handler();
					remove_filter( 'wp_doing_ajax', '__return_true' );
				}

				// PHPunit
				$this->assertSame( array(), $caught_warnings, $test_value['test_condition_name'] . '（警告が発生しないこと）' );
				$this->assertSame( array(), $non_string_sanitize_key_args, $test_value['test_condition_name'] . '（sanitize_key() に文字列以外を渡さないこと）' );
				$this->assertSame( $test_value['expected_slug'], $post_type['slug'], $test_value['test_condition_name'] );
				$this->assertSame( $test_value['expected_keys'], array_keys( $post_type ), $test_value['test_condition_name'] . '（返り値の項目が管理画面・公開側それぞれの形であること）' );
				print PHP_EOL;
				print $test_value['test_condition_name'] . PHP_EOL;
			}
		} finally {
			// 観測用のフィルターを外す（途中で失敗しても他のテストへ持ち越さない。グローバルな状態は tear_down() で元に戻す）
			remove_filter( 'sanitize_key', $sanitize_key_observer, 10 );
		}
	}


	/**
	 * vk_sanitize_array() のテスト。
	 * 配列以外の値を渡した場合に「Undefined variable $return」警告を
	 * 出さずに空配列を返すこと（$return の初期化を is_array() 判定の
	 * 外へ出した修正）を確認する。
	 */
	function test_vk_sanitize_array() {

		$tests = array(
			array(
				'test_condition_name' => '連想配列を渡した場合 => wp_kses_post を通した配列で取得できる',
				'input'               => array(
					'a' => '<b>bold</b>',
					'b' => 'plain',
				),
				'expected'            => array(
					'a' => '<b>bold</b>',
					'b' => 'plain',
				),
			),
			array(
				'test_condition_name' => '空配列を渡した場合 => 空配列のまま取得できる',
				'input'               => array(),
				'expected'            => array(),
			),
			array(
				'test_condition_name' => '配列以外（文字列）を渡した場合 => 警告を出さずに空配列を取得できる',
				'input'               => 'not-an-array',
				'expected'            => array(),
			),
		);

		print PHP_EOL;
		print '------------------------------------' . PHP_EOL;
		print 'test_vk_sanitize_array' . PHP_EOL;
		print '------------------------------------' . PHP_EOL;

		foreach ( $tests as $test_value ) {

			// PHP の警告・非推奨通知が発生したかどうかを検知するための一時的なエラーハンドラ
			$caught_warnings = array();
			set_error_handler(
				function ( $errno, $errstr ) use ( &$caught_warnings ) {
					$caught_warnings[] = $errstr;
					return true;
				},
				E_WARNING | E_DEPRECATED | E_NOTICE
			);

			$actual = vk_sanitize_array( $test_value['input'] );

			restore_error_handler();

			// PHPunit
			$this->assertSame( array(), $caught_warnings, $test_value['test_condition_name'] . '（警告が発生しないこと）' );
			$this->assertEquals( $test_value['expected'], $actual, $test_value['test_condition_name'] );
			print PHP_EOL;
			print $test_value['test_condition_name'] . PHP_EOL;
		}
	}

}
