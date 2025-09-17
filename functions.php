<?php
/**
 * Functions
 *
 * @category   Theme
 * @package    Welcart
 * @subpackage WElcart BAsic
 * @author     welcart.com
 * @license    https://www.gnu.org/licenses/gpl-3.0.txt GNU/GPLv3
 * @link       https://www.welcart.com
 * @since      1.0.0
 */



/**
 * Enqueue Style Function
 *
 * @return void
 */
function welcart_basic_child_enqueue_styles() {

	$parent_dir = get_template_directory_uri();

	wp_enqueue_style( 'parent-style', $parent_dir . '/style.css', array(), '1.0.0' );
	wp_enqueue_style( 'parent_usces_cart', $parent_dir . '/usces_cart.css', array(), '1.0.0' );
}
add_action( 'wp_enqueue_scripts', 'welcart_basic_child_enqueue_styles', 9 );


function remove_image_generation($sizes) {
	unset( $sizes['thumbnail'] );
	unset( $sizes['medium'] );
	unset( $sizes['large'] );
	unset( $sizes['medium_large']);
	unset( $sizes['1536x1536']);
	unset( $sizes['2048x2048']);
	return $sizes;
}
add_filter( 'intermediate_image_sizes_advanced', 'remove_image_generation' );
add_filter('big_image_size_threshold', '__return_false'); // スケール画像（full）を停止

// 明示的にShopページを指定
add_filter( 'usces_filter_get_shop_page_id', 'force_welcart_shop_page' );
function force_welcart_shop_page( $shop_page_id ) {
    // 固定ページ「shop」のIDを指定
    return 41; // ← ここを実際のshop固定ページのIDに置き換えてください
}

function custom_enqueue_styles() {
	$parent_dir = get_stylesheet_directory_uri();
    wp_enqueue_style(
        'custom-style', // CSSのハンドル名 (任意)
        $parent_dir . '/custom.css', // CSSファイルのパス
        array(), // 依存するスタイルシートのハンドル名（例：'twentyseventeen-style'）
        '1.0.3' , // バージョン (変更履歴を考慮)
        'all' // メディアタイプ
    );
}
add_action( 'wp_enqueue_scripts', 'custom_enqueue_styles', 530000 );


function get_current_season_code() {
    $month = date('n');
    $day = date('j');

    if ($month >= 3 && $month <= 5) {
        return 'SP'; // 春
    } elseif ($month >= 6 && $month <= 8) {
        return 'SU'; // 夏
    } elseif ($month == 9) {
        return ($day < 15) ? 'SU' : 'FA'; // 9月上旬は夏、9月中旬〜秋
    } elseif ($month == 10 || $month == 11) {
        return 'FA'; // 秋
    } else {
        return 'WI'; // 冬
    }
}




/**
 * Plugin Name: Welcart クリックポストCSV出力（デバッグ修正版）
 * Description: Welcartの注文データをクリックポスト用CSVに変換して出力。必ず debug.log にエラーを出力します。
 * Author: あなた
 * Version: 1.2
 */

if ( ! defined( 'ABSPATH' ) ) exit;

// ==== デバッグを強制有効化 ====
ini_set('log_errors', 'On');
ini_set('error_log', WP_CONTENT_DIR . '/debug.log');
if ( ! defined('WP_DEBUG') ) define('WP_DEBUG', true);
if ( ! defined('WP_DEBUG_LOG') ) define('WP_DEBUG_LOG', true);
if ( ! defined('WP_DEBUG_DISPLAY') ) define('WP_DEBUG_DISPLAY', false);

add_action('admin_menu', function () {
    add_menu_page(
        'クリックポストCSV',
        'クリックポストCSV',
        'manage_options',
        'clickpost-csv',
        'render_clickpost_page'
    );
});

// ダウンロード処理を別アクションで実行
add_action('admin_post_clickpost_csv_download', 'clickpost_generate_csv');

function render_clickpost_page() {
    global $wpdb;

    // 発送済み・返金・キャンセル除外（既存のまま）
    $orders = $wpdb->get_results("
        SELECT * FROM {$wpdb->prefix}usces_order
        WHERE order_status!='completion,' AND order_status!='cancel,'  AND order_status!='refund,'
        ORDER BY ID DESC
        LIMIT 40
    ");

    echo '<div class="wrap"><h1>クリックポストCSV</h1>';

    // CSVダウンロードボタン（既存のまま）
    echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'" style="display:inline-block;margin-right:10px;">';
    echo '<input type="hidden" name="action" value="clickpost_csv_download">';
    submit_button('CSVダウンロード', 'secondary', '', false);
    echo '</form>';

    // PDFダウンロードボタン（JS用に変更）
    echo '<button id="pdf-download" class="button button-secondary">PDFダウンロード</button>';

	$dt = new DateTime('now', new DateTimeZone('Asia/Tokyo'));
    $now_date = '現在時間：' . $dt->format('Y年m月d日 H:i:s v');

    // 注文一覧テーブル
    echo '<div id="clickpost-table">';
	echo '<h2 style="width: 50%;display: inline-block;">注文伝票</h2>';
	echo '<h3 style="width: 50%;display: inline-block;text-align: right;">' .$now_date .'</h3>';
    echo '<table class="wp-list-table widefat fixed striped"><thead><tr>';
    echo '<th width="5%">ID</th><th width="15%">決済ID</th><th width="8%">氏名</th><th width="6%">郵便番号</th><th>住所</th><th width="10%">注文内容</th><th width="13%">注文日</th></tr></thead><tbody>';

    foreach ($orders as $order) {
        $delivery = @unserialize($order->order_delivery);
        if (!$delivery || !is_array($delivery)) continue;

        // 決済ID取得
        $trans_id = $wpdb->get_var($wpdb->prepare(
            "SELECT meta_value FROM {$wpdb->prefix}usces_order_meta 
             WHERE order_id = %d AND meta_key = 'wc_trans_id' LIMIT 1",
            $order->ID
        ));

        $name = trim(($delivery['name1'] ?? '') . ' ' . ($delivery['name2'] ?? ''));
        $zip  = $delivery['zipcode'] ?? $order->order_zip;
        $addr = ($delivery['pref'] ?? $order->order_pref)
              . ($delivery['address1'] ?? $order->order_address1)
              . ($delivery['address2'] ?? $order->order_address2)
              . ($delivery['address3'] ?? $order->order_address3);

        $cart = @unserialize($order->order_cart);
        $items = [];
        if (is_array($cart)) {
            foreach ($cart as $item) {
                $sku  = $item['sku'] ?? '商品';
                $qty  = $item['quantity'] ?? 1;
                $items[] = "{$sku} x {$qty}";
            }
        }

        echo '<tr>';
        echo '<td>'.esc_html($order->ID).'</td>';
        echo '<td>'.esc_html($trans_id).'</td>';
        echo '<td>'.esc_html($name).'</td>';
        echo '<td>'.esc_html($zip).'</td>';
        echo '<td>'.esc_html($addr).'</td>';
        echo '<td>'.implode("<br />", $items).'</td>';
        echo '<td>'.esc_html($order->order_date).'</td>';
        echo '</tr>';
    }

    echo '</tbody></table></div>'; // #clickpost-table を閉じる
    echo '</div>';

	$dt = new DateTime('now', new DateTimeZone('Asia/Tokyo'));
    $filename = 'clickpost_PDF_' . $dt->format('Ymd_His_v') . '.pdf';

    // JS追加：別タブでPDF表示
	echo '<script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js" integrity="sha512-GsLlZN/3F2ErC5ifS5QtgpiJtWd43JWSuIgh7mbzZ8zBps+dvLusV+eNQATqgA/HdeKFVgA5v3S/cIrLF7QnIg==" crossorigin="anonymous" referrerpolicy="no-referrer"></script>';

	echo "<script>
	var filename_pdf = '" . $filename . "';

	document.getElementById('pdf-download').addEventListener('click', function() {
		const element = document.getElementById('clickpost-table');
		const opt = {
			margin: 3, // 余白
			filename: filename_pdf,
			image: { type: 'jpeg', quality: 0.5 },
			html2canvas: { scale: 2, useCORS: true },
			jsPDF: { format: 'A4', orientation: 'l' }
		};

		html2pdf().set(opt).from(element).save();
	});
	</script>";
}


// PDF出力処理（未使用）
add_action('admin_post_clickpost_pdf_download', function() use ($wpdb) {
    require_once(ABSPATH . 'wp-admin/includes/class-pclzip.php'); // WordPress標準のライブラリでOK
    require_once(ABSPATH . 'wp-admin/includes/file.php');

    // TCPDFやmPDFなどのライブラリが必要
    if (!class_exists('TCPDF')) {
        wp_die('TCPDF がインストールされていません。');
    }

    // DB取得
    $orders = $wpdb->get_results("
		SELECT * FROM {$wpdb->prefix}usces_order
		WHERE order_status!='completion,' AND order_status!='cancel,'  AND order_status!='refund,'
		ORDER BY ID DESC LIMIT 40
    ");

    // 日本時刻でファイル名
    $dt = new DateTime('now', new DateTimeZone('Asia/Tokyo'));
    $filename = 'clickpost_' . $dt->format('Ymd_His') . '.pdf';

    // PDF生成開始
    $pdf = new TCPDF();
    $pdf->AddPage();
    $pdf->SetFont('kozminproregular', '', 10);

    // テーブルHTMLを組み立て
    $html = '<h1>クリックポスト注文一覧</h1>';
    $html .= '<table border="1" cellpadding="4">';
    $html .= '<tr><th>ID</th><th>決済ID</th><th>氏名</th><th>郵便番号</th><th>住所</th><th>内容品</th><th>注文日</th></tr>';

    foreach ($orders as $order) {
        $delivery = @unserialize($order->order_delivery);
        if (!$delivery || !is_array($delivery)) continue;

        $trans_id = $wpdb->get_var($wpdb->prepare(
            "SELECT meta_value FROM {$wpdb->prefix}usces_order_meta 
             WHERE order_id = %d AND meta_key = 'wc_trans_id' LIMIT 1",
            $order->ID
        ));

        $name = trim(($delivery['name1'] ?? '') . ' ' . ($delivery['name2'] ?? ''));
        $zip  = $delivery['zipcode'] ?? $order->order_zip;
        $addr = ($delivery['pref'] ?? $order->order_pref)
              . ($delivery['address1'] ?? $order->order_address1)
              . ($delivery['address2'] ?? $order->order_address2)
              . ($delivery['address3'] ?? $order->order_address3);

        $cart = @unserialize($order->order_cart);
        $items = [];
        if (is_array($cart)) {
            foreach ($cart as $item) {
                $sku  = $item['sku'] ?? '商品';
                $qty  = $item['quantity'] ?? 1;
                $items[] = "{$sku} x{$qty}";
            }
        }

        $html .= '<tr>';
        $html .= '<td>'.$order->ID.'</td>';
        $html .= '<td>'.$trans_id.'</td>';
        $html .= '<td>'.$name.'</td>';
        $html .= '<td>'.$zip.'</td>';
        $html .= '<td>'.$addr.'</td>';
        $html .= '<td>'.implode(' / ', $items).'</td>';
        $html .= '<td>'.$order->order_date.'</td>';
        $html .= '</tr>';
    }
    $html .= '</table>';

    $pdf->writeHTML($html);
    $pdf->Output($filename, 'D'); // ダウンロード
    exit;
});

function clickpost_generate_csv() {
    global $wpdb;

    // 発送済み・返金・キャンセル除外
    $orders = $wpdb->get_results("
        SELECT * FROM {$wpdb->prefix}usces_order
        WHERE order_status!='completion,' AND order_status!='cancel,'  AND order_status!='refund,'
        ORDER BY ID DESC
        LIMIT 40
    ");

    $csv = [];
    // ✅ クリックポスト用ヘッダー（不要列はユーザー側で削除可能）
    $csv[] = [
		'お届け先郵便番号',
		'お届け先氏名',
		'お届け先敬称',
		'お届け先住所1行目',
		'お届け先住所2行目',
		'お届け先住所3行目',
		'お届け先住所4行目',
		'内容品'
    ];

    foreach ($orders as $order) {
        $delivery = @unserialize($order->order_delivery);
        if (!$delivery || !is_array($delivery)) continue;

        $name  = trim(($delivery['name1'] ?? '') . ' ' . ($delivery['name2'] ?? ''));
        $zip   = $delivery['zipcode'] ?? $order->order_zip;
        $addr1 = $delivery['pref'] ?? $order->order_pref;
        $addr2 = $delivery['address1'] ?? $order->order_address1;
        $addr3 = $delivery['address2'] ?? '';
        $addr4 = $delivery['address3'] ?? '';

        $cart = @unserialize($order->order_cart);
        $items = [];
        $sku_first = '';
        $title_first = '';
        if (is_array($cart)) {
            foreach ($cart as $item) {
                $sku  = $item['sku'] ?? '';
                $qty  = $item['quantity'] ?? 1;
                $items[] = "{$sku} x{$qty}";
                if ($sku_first === '') {
                    $sku_first = $sku;
                    $title_first = get_the_title($item['post_id'] ?? 0);
                }
            }
        }

        $csv[] = [
            $zip,                     	// A お届け先郵便番号
            $name,						// B お届け先氏名
            ' 様',						// C お届け先敬称
            $addr1,             // D お届け先住所1行目 $addr1
            $addr2,                     // E お届け先住所2行目 $addr2
            $addr3,                    // F お届け先住所3行目 $addr3
			$addr4,
            'ミルワーム'
        ];
    }

	$dt = new DateTime('now', new DateTimeZone('Asia/Tokyo'));
    $filename = 'clickpost_CSV_' . $dt->format('Ymd_His') . '.csv';

    if (ob_get_length()) ob_end_clean();
    header('Content-Type: application/octet-stream');
    header("Content-Disposition: attachment; filename={$filename}");

    $out = fopen('php://output', 'w');
    foreach ($csv as $line) {
        fputcsv($out, array_map(function ($v) {
            return mb_convert_encoding($v, 'SJIS-win', 'UTF-8');
        }, $line));
    }
    fclose($out);
    exit;
}
