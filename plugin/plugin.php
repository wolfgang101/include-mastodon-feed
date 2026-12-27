<?php
/*
  Plugin Name: Include Mastodon Feed
	Plugin URI: https://wolfgang.lol/code/include-mastodon-feed-wordpress-plugin
	Description: Plugin providing [include-mastodon-feed] shortcode
	Version: 2.2.0
	Author: wolfgang.lol
	Author URI: https://wolfgang.lol
  License: MIT
  License URI: https://directory.fsf.org/wiki/License:Expat
*/

namespace IncludeMastodonFeedPlugin;

// set defaults
$constants = [
  [
    'key' => 'INCLUDE_MASTODON_FEED_DEBUG',
    'value' => false,
  ],
  [
    'key' => 'INCLUDE_MASTODON_FEED_CACHE',
    'value' => false,
  ],
  [
    'key' => 'INCLUDE_MASTODON_FEED_CACHE_DURATION',
    'value' => 300,
  ],
  [
    'key' => 'INCLUDE_MASTODON_FEED_DEFAULT_INSTANCE',
    'value' => false,
  ],
  [
    'key' => 'INCLUDE_MASTODON_FEED_LIMIT',
    'value' => 20,
  ],
  [
    'key' => 'INCLUDE_MASTODON_FEED_EXCLUDE_BOOSTS',
    'value' => false,
  ],
  [
    'key' => 'INCLUDE_MASTODON_FEED_EXCLUDE_REPLIES',
    'value' => false,
  ],
  [
    'key' => 'INCLUDE_MASTODON_FEED_EXCLUDE_CONVERSATIONSTARTERS',
    'value' => false,
  ],
  [
    'key' => 'INCLUDE_MASTODON_FEED_ONLY_PINNED',
    'value' => false,
  ],
  [
    'key' => 'INCLUDE_MASTODON_FEED_ONLY_MEDIA',
    'value' => false,
  ],
  [
    'key' => 'INCLUDE_MASTODON_FEED_PRESERVE_IMAGE_ASPECT_RATIO',
    'value' => false,
  ],
  [
    'key' => 'INCLUDE_MASTODON_FEED_IMAGE_SIZE',
    'value' => 'preview',
  ],
  [
    'key' => 'INCLUDE_MASTODON_FEED_IMAGE_LINK',
    'value' => 'status',
  ],
  [
    'key' => 'INCLUDE_MASTODON_FEED_TAGGED',
    'value' => false,
  ],
  [
    'key' => 'INCLUDE_MASTODON_FEED_EXCLUDE_TAGS',
    'value' => false,
  ],
  [
    'key' => 'INCLUDE_MASTODON_FEED_LINKTARGET',
    'value' => '_self',
  ],
  [
    'key' => 'INCLUDE_MASTODON_FEED_SHOW_PREVIEWCARDS',
    'value' => true,
  ],

  // set styles
  [
    'key' => 'INCLUDE_MASTODON_FEED_DARKMODE',
    'value' => false,
  ],
  [
    'key' => 'INCLUDE_MASTODON_FEED_STYLE_BG_LIGHT_COLOR',
    'value' => 'rgba(100, 100, 100, 0.15)',
  ],
  [
    'key' => 'INCLUDE_MASTODON_FEED_STYLE_BG_DARK_COLOR',
    'value' => 'rgba(155, 155, 155, 0.15)',
  ],
  [
    'key' => 'INCLUDE_MASTODON_FEED_STYLE_ACCENT_COLOR',
    'value' => 'rgb(86, 58, 204)',
  ],
  [
    'key' => 'INCLUDE_MASTODON_FEED_STYLE_ACCENT_FONT_COLOR',
    'value' => 'rgb(255, 255, 255)',
  ],
  [
    'key' => 'INCLUDE_MASTODON_FEED_STYLE_BORDER_RADIUS',
    'value' => '0.25rem',
  ],
  [
    'key' => 'INCLUDE_MASTODON_FEED_HIDE_STATUS_META',
    'value' => false,
  ],
  [
    'key' => 'INCLUDE_MASTODON_FEED_HIDE_DATETIME',
    'value' => false,
  ],
  // set texts and localization
  [
    'key' => 'INCLUDE_MASTODON_FEED_TEXT_LOADING',
    'value' => 'Loading Mastodon feed...',
  ],
  [
    'key' => 'INCLUDE_MASTODON_FEED_TEXT_NO_STATUSES',
    'value' => 'No statuses available',
  ],
  [
    'key' => 'INCLUDE_MASTODON_FEED_TEXT_BOOSTED',
    'value' => 'boosted 🚀',
  ],
  [
    'key' => 'INCLUDE_MASTODON_FEED_TEXT_VIEW_ON_INSTANCE',
    'value' => 'view on instance',
  ],
  [
    'key' => 'INCLUDE_MASTODON_FEED_TEXT_SHOW_CONTENT',
    'value' => 'Show content',
  ],
  [
    'key' => 'INCLUDE_MASTODON_FEED_TEXT_PERMALINK_PRE',
    'value' => 'on',
  ],
  [
    'key' => 'INCLUDE_MASTODON_FEED_TEXT_PERMALINK_POST',
    'value' => '',
  ],
  [
    'key' => 'INCLUDE_MASTODON_FEED_TEXT_EDITED',
    'value' => '(edited)',
  ],
  [
    'key' => 'INCLUDE_MASTODON_FEED_DATE_LOCALE',
    'value' => 'en-US',
  ],
  [
    'key' => 'INCLUDE_MASTODON_FEED_DATE_OPTIONS',
    'value' => "{}",
  ],
];
foreach($constants as $constant) {
  if(!defined($constant['key'])) {
      define($constant['key'], $constant['value']);
  }
}
unset($constants);

add_action('rest_api_init', function () {
    register_rest_route('include-mastodon-feed/v1', '/feed/', [
        'methods'  => 'GET',
        'callback' => __NAMESPACE__ . '\handle_feed_auth_request',
        // public, but only for urls that were generated (and signed) by this site
        'permission_callback' => function(\WP_REST_Request $request) {
            $expected = sign_feed_url((string) $request->get_param('url'), (string) $request->get_param('auth'));
            return hash_equals($expected, (string) $request->get_param('sig'));
        },
        'args'     => [
            'url' => [
                'required'          => true,
                'validate_callback' => function($param, $request, $key) {
                    return wp_http_validate_url($param);
                },
                'sanitize_callback' => 'sanitize_url',
            ],
            'sig' => [
                'required'          => true,
                'type'              => 'string',
            ],
            'auth' => [
                'required'          => false,
                'validate_callback' => function($param, $request, $key) {
                    return is_string($param);
                },
                'sanitize_callback' => 'sanitize_text_field',
            ],
        ],
    ]);
});

function sign_feed_url($url, $auth = '') {
  return wp_hash('include-mastodon-feed|' . $auth . '|' . $url);
}

// "https://Example.org/" -> "example.org", so config values and shortcode attributes compare equal
function normalize_instance($instance) {
  $instance = strtolower(trim((string) $instance));
  $instance = preg_replace('#^https?://#', '', $instance);
  return rtrim($instance, '/');
}

/*
 * Looks up an entry of INCLUDE_MASTODON_FEED_AUTH.
 * Each token is tied to one instance and is never sent anywhere else:
 *   'mykey' => ['instance' => 'example.org', 'token' => '...']
 * The old format ('mykey' => '...') is still accepted, tied to INCLUDE_MASTODON_FEED_DEFAULT_INSTANCE.
 * Returns ['instance' => ..., 'token' => ...] or an error message.
 */
function get_auth_config($key) {
  if(!defined('INCLUDE_MASTODON_FEED_AUTH') || !is_array(INCLUDE_MASTODON_FEED_AUTH)) {
    return 'missing configuration (auth)';
  }
  if(!is_string($key) || '' === $key || !isset(INCLUDE_MASTODON_FEED_AUTH[$key])) {
    return 'missing configuration (auth reference "' . sanitize_text_field((string) $key) . '")';
  }
  $entry = INCLUDE_MASTODON_FEED_AUTH[$key];
  if(is_string($entry)) {
    if(false === INCLUDE_MASTODON_FEED_DEFAULT_INSTANCE || '' === normalize_instance(INCLUDE_MASTODON_FEED_DEFAULT_INSTANCE)) {
      return 'auth reference "' . sanitize_text_field($key) . '" uses the old configuration format - add the instance it belongs to (see config-example.php)';
    }
    $entry = ['instance' => INCLUDE_MASTODON_FEED_DEFAULT_INSTANCE, 'token' => $entry];
  }
  if(!is_array($entry) || empty($entry['instance']) || empty($entry['token']) || !is_string($entry['instance']) || !is_string($entry['token'])) {
    return 'invalid configuration (auth reference "' . sanitize_text_field($key) . '" needs "instance" and "token")';
  }
  return [
    'instance' => normalize_instance($entry['instance']),
    'token' => sanitize_text_field($entry['token']),
  ];
}

function get_user_agent() {
  $userAgent = '';
  if(defined('INCLUDE_MASTODON_FEED_USER_AGENT')) {
    // protect against header injection
    $userAgent = sanitize_text_field(INCLUDE_MASTODON_FEED_USER_AGENT);
  }
  // fall back to the default if the constant is unset or sanitizes to nothing
  if('' === $userAgent) {
    $pluginData = get_file_data(__FILE__, ['Version' => 'Version']);
    $userAgent = 'IncludeMastodonFeed/' . $pluginData['Version'] . ' (+' . home_url() . ')';
  }
  return $userAgent;
}

function handle_feed_auth_request(\WP_REST_Request $request) {
    $auth = $request->get_param('auth');
    $url = $request->get_param('url');

    if (empty($url)) {
        return new \WP_Error('invalid_request', '"url" missing.', ['status' => 400]);
    }

    $cacheKey = 'include_mastodon_feed_' . md5($url);
    $headers = [
      'Content-Type' => 'application/json',
    ];
    if(!empty($auth)) {
      $authConfig = get_auth_config($auth);
      if(!is_array($authConfig)) {
        return new \WP_Error('invalid_request', 'Auth token for key not found: ' . $auth, ['status' => 403]);
      }
      // only ever send the token to the instance it belongs to, and only over https
      $urlParts = wp_parse_url($url);
      $urlInstance = strtolower(($urlParts['host'] ?? '') . (isset($urlParts['port']) ? ':' . $urlParts['port'] : ''));
      if('https' !== strtolower($urlParts['scheme'] ?? '') || $urlInstance !== $authConfig['instance']) {
        return new \WP_Error('invalid_request', 'Auth token is not configured for this instance.', ['status' => 403]);
      }
      $authToken = $authConfig['token'];
      $headers['Authorization'] = 'Bearer ' . $authToken;
      $cacheKey .=  '_' . md5($auth.$authToken);
    }

    $response = cache_get($cacheKey);
    if(false === $response) {
      // wp_safe_remote_get() refuses local and private addresses, also after DNS lookup
      $httpResponse = wp_safe_remote_get($url, [
        'headers' => $headers,
        'user-agent' => get_user_agent(),
        'timeout' => 10,
        // never follow redirects: the token must not travel to another host
        'redirection' => 0,
      ]);
      if(is_wp_error($httpResponse)) {
        return new \WP_Error('http_error', $httpResponse->get_error_message(), ['status' => 500]);
      }
      $statusCode = (int) wp_remote_retrieve_response_code($httpResponse);
      if($statusCode < 200 || $statusCode >= 300) {
        return new \WP_Error('http_error', 'Mastodon API responded with status ' . $statusCode, ['status' => 502]);
      }
      $rawResponse = wp_remote_retrieve_body($httpResponse);

      try {
        $response = json_decode($rawResponse);
        cache_set($cacheKey, $response, INCLUDE_MASTODON_FEED_CACHE_DURATION);
      }
      catch(\Exception $e) {
        return new \WP_Error('json_error', $e->getMessage(), ['status' => 500]);
      }
    }
    return rest_ensure_response($response);
}

function cache_set($key, $data, $expiration = 300) {
  if (wp_using_ext_object_cache()) {
      wp_cache_set($key, $data, 'include_mastodon_feed', $expiration);
  } else {
      set_transient($key, $data, $expiration);
  }
}

function cache_get($key) {
  if (wp_using_ext_object_cache()) {
      $data = wp_cache_get($key, 'include_mastodon_feed');
      if ($data !== false) {
          return $data;
      }
  }
  $data = get_transient($key);
  if ($data !== false) {
      return $data;
  }
  return false;
}

// Escapes a text for HTML and then for JavaScript. esc_html() alone keeps backslashes, so a
// shortcode attribute with "\\u003c" would become "<" in the script and run as HTML.
function js_string($text) {
  return wp_json_encode(esc_html((string) $text), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_QUOT);
}

function error($msg) {
  return '<strong>include-mastodon-feed: </strong> ' . $msg;
}


function gutenberg_block_render_callback($attributes) {
  // Convert camelCase attribute names to snake_case for compatibility with display_feed
  $atts = [
    'instance' => $attributes['instance'] ?? '',
    'account' => $attributes['account'] ?? '',
    'tag' => $attributes['tag'] ?? '',
    'limit' => $attributes['limit'] ?? INCLUDE_MASTODON_FEED_LIMIT,
    'tagged' => $attributes['tagged'] ?? INCLUDE_MASTODON_FEED_TAGGED,
    'excludeboosts' => $attributes['excludeBoosts'] ?? INCLUDE_MASTODON_FEED_EXCLUDE_BOOSTS,
    'excludereplies' => $attributes['excludeReplies'] ?? INCLUDE_MASTODON_FEED_EXCLUDE_REPLIES,
    'excludeconversationstarters' => $attributes['excludeConversationStarters'] ?? INCLUDE_MASTODON_FEED_EXCLUDE_CONVERSATIONSTARTERS,
    'onlypinned' => $attributes['onlyPinned'] ?? INCLUDE_MASTODON_FEED_ONLY_PINNED,
    'onlymedia' => $attributes['onlyMedia'] ?? INCLUDE_MASTODON_FEED_ONLY_MEDIA,
    'showpreviewcards' => $attributes['showPreviewCards'] ?? INCLUDE_MASTODON_FEED_SHOW_PREVIEWCARDS,
    'hidestatusmeta' => $attributes['hideStatusMeta'] ?? INCLUDE_MASTODON_FEED_HIDE_STATUS_META,
    'hidedatetime' => $attributes['hideDateTime'] ?? INCLUDE_MASTODON_FEED_HIDE_DATETIME,
    'darkmode' => $attributes['darkmode'] ?? INCLUDE_MASTODON_FEED_DARKMODE,
    'preserveimageaspectratio' => $attributes['preserveImageAspectRatio'] ?? INCLUDE_MASTODON_FEED_PRESERVE_IMAGE_ASPECT_RATIO,
    'imagesize' => $attributes['imageSize'] ?? INCLUDE_MASTODON_FEED_IMAGE_SIZE,
    'imagelink' => $attributes['imageLink'] ?? INCLUDE_MASTODON_FEED_IMAGE_LINK,
  ];
  
  return display_feed($atts);
}

function register_gutenberg_block() {

  register_block_type( __DIR__ .'/gutenberg/build', [
    'name' => 'include-mastodon-feed/gutenberg-block',
    'api_version' => 3,
    'attributes'      => [
      'gutenbergType'    => [
        'type'      => 'string',
      ],
      'instance'    => [
        'type'      => 'string',
      ],
      'account' => [
        'type'      => 'string',
      ],
      'tag' => [
        'type'      => 'string',
      ],
      'limit' => [
        'type'    => 'integer',
      ],
      'tagged' => [
        'type'      => 'string',
      ],
      'excludeBoosts' => [
        'type' => 'boolean',
      ],
      'excludeReplies' => [
        'type' => 'boolean',
      ],
      'excludeConversationStarters' => [
        'type' => 'boolean',
      ],
      'onlyPinned' => [
        'type' => 'boolean',
      ],
      'onlyMedia' => [
        'type' => 'boolean',
      ],
      'showPreviewCards' => [
        'type' => 'boolean',
      ],
      'hideStatusMeta' => [
        'type' => 'boolean',
      ],
      'hideDateTime' => [
        'type' => 'boolean',
      ],
      'darkmode' => [
        'type' => 'boolean',
      ],
      'preserveImageAspectRatio' => [
        'type' => 'boolean',
      ],
      'imageSize' => [
        'type' => 'string',
      ],
      'imageLink' => [
        'type' => 'string',
      ],
    ],
    'render_callback' => __NAMESPACE__ . '\gutenberg_block_render_callback'
  ] );

}
add_action( 'init', __NAMESPACE__ . '\register_gutenberg_block' );

function register_assets() {
  $cssPath = __DIR__ . '/assets/include-mastodon-feed.css';
  $jsPath  = __DIR__ . '/assets/include-mastodon-feed.js';
  $cssVer  = file_exists($cssPath) ? filemtime($cssPath) : false;
  $jsVer   = file_exists($jsPath) ? filemtime($jsPath) : false;

  wp_register_style(
    'include-mastodon-feed',
    plugins_url('assets/include-mastodon-feed.css', __FILE__),
    [],
    $cssVer
  );

  // dynamic style variables, attached to the registered stylesheet
  $inlineVars = ':root {'
    . '--include-mastodon-feed-bg-light: ' . filter_var( INCLUDE_MASTODON_FEED_STYLE_BG_LIGHT_COLOR, FILTER_UNSAFE_RAW ) . ';'
    . '--include-mastodon-feed-bg-dark: ' . filter_var( INCLUDE_MASTODON_FEED_STYLE_BG_DARK_COLOR, FILTER_UNSAFE_RAW ) . ';'
    . '--include-mastodon-feed-accent-color: ' . filter_var( INCLUDE_MASTODON_FEED_STYLE_ACCENT_COLOR, FILTER_UNSAFE_RAW ) . ';'
    . '--include-mastodon-feed-accent-font-color: ' . filter_var( INCLUDE_MASTODON_FEED_STYLE_ACCENT_FONT_COLOR, FILTER_UNSAFE_RAW ) . ';'
    . '--include-mastodon-feed-border-radius: ' . filter_var( INCLUDE_MASTODON_FEED_STYLE_BORDER_RADIUS, FILTER_UNSAFE_RAW ) . ';'
    . '}';
  wp_add_inline_style('include-mastodon-feed', $inlineVars);

  // sanitizes HTML from the Mastodon API before it is inserted (https://github.com/cure53/DOMPurify)
  wp_register_script(
    'include-mastodon-feed-dompurify',
    plugins_url('assets/vendor/dompurify/purify.min.js', __FILE__),
    [],
    '3.5.2',
    true
  );

  wp_register_script(
    'include-mastodon-feed',
    plugins_url('assets/include-mastodon-feed.js', __FILE__),
    ['include-mastodon-feed-dompurify'],
    $jsVer,
    true
  );

  if(true === INCLUDE_MASTODON_FEED_DEBUG) {
    wp_add_inline_script('include-mastodon-feed', 'window.includeMastodonFeedDebug = true;', 'before');
  }
}
// register early (priority 1) so the handle exists before we conditionally enqueue below
add_action('wp_enqueue_scripts', __NAMESPACE__ . '\register_assets', 1);

// Best-effort detection: does the main queried post contain our shortcode or block?
// Runs before the theme enqueues its styles, so when a feed is present we can enqueue
// the stylesheet into the <head> ahead of the theme/child-theme CSS. That lets theme
// rules override ours through normal cascade order, without needing !important.
// This can't catch every placement (widgets, archive loops, page builders, FSE
// templates, do_shortcode() in a theme file); those fall back to the render-time
// enqueue in display_feed() and simply load in the footer as before.
function feed_in_queried_content() {
  $queried = get_queried_object();
  if(!($queried instanceof \WP_Post)) {
    return false;
  }
  return has_shortcode($queried->post_content, 'include-mastodon-feed')
    || has_block('include-mastodon-feed/gutenberg-block', $queried->post_content);
}

function maybe_enqueue_assets() {
  if(feed_in_queried_content()) {
    wp_enqueue_style('include-mastodon-feed');
    wp_enqueue_script('include-mastodon-feed');
  }
}
// priority 5: after register_assets (1), before a typical theme's enqueue (10)
add_action('wp_enqueue_scripts', __NAMESPACE__ . '\maybe_enqueue_assets', 5);

function display_feed($atts) {
  $atts = shortcode_atts(
      array(
          'instance' => ( INCLUDE_MASTODON_FEED_DEFAULT_INSTANCE === false ? false : filter_var( INCLUDE_MASTODON_FEED_DEFAULT_INSTANCE, FILTER_UNSAFE_RAW ) ),
					'account' => false,
          'tag' => false,
          'cache' => filter_var(esc_html(INCLUDE_MASTODON_FEED_CACHE), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE),
          'auth' => false,
          'limit' => INCLUDE_MASTODON_FEED_LIMIT,
          'excludeboosts' => filter_var(esc_html(INCLUDE_MASTODON_FEED_EXCLUDE_BOOSTS), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE),
          'excludereplies' => filter_var(esc_html(INCLUDE_MASTODON_FEED_EXCLUDE_REPLIES), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE),
          'excludeconversationstarters' => filter_var(esc_html(INCLUDE_MASTODON_FEED_EXCLUDE_CONVERSATIONSTARTERS), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE),
          'onlypinned' => filter_var(esc_html(INCLUDE_MASTODON_FEED_ONLY_PINNED), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE),
          'onlymedia' => filter_var(esc_html(INCLUDE_MASTODON_FEED_ONLY_MEDIA), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE),
          'preserveimageaspectratio' => filter_var(esc_html(INCLUDE_MASTODON_FEED_PRESERVE_IMAGE_ASPECT_RATIO), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE),
          'imagesize' => INCLUDE_MASTODON_FEED_IMAGE_SIZE,
          'imagelink' => INCLUDE_MASTODON_FEED_IMAGE_LINK,
          'tagged' => INCLUDE_MASTODON_FEED_TAGGED,
          'excludetags' => INCLUDE_MASTODON_FEED_EXCLUDE_TAGS,
          'linktarget' => INCLUDE_MASTODON_FEED_LINKTARGET,
          'showpreviewcards' => filter_var(esc_html(INCLUDE_MASTODON_FEED_SHOW_PREVIEWCARDS), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE),
          'hidestatusmeta' => filter_var(esc_html(INCLUDE_MASTODON_FEED_HIDE_STATUS_META), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE),
          'hidedatetime' => filter_var(esc_html(INCLUDE_MASTODON_FEED_HIDE_DATETIME), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE),
          'text-loading' => INCLUDE_MASTODON_FEED_TEXT_LOADING,
          'text-nostatuses' => INCLUDE_MASTODON_FEED_TEXT_NO_STATUSES,
          'text-boosted' => INCLUDE_MASTODON_FEED_TEXT_BOOSTED,
          'text-viewoninstance' => INCLUDE_MASTODON_FEED_TEXT_VIEW_ON_INSTANCE,
          'text-showcontent' => INCLUDE_MASTODON_FEED_TEXT_SHOW_CONTENT,
          'text-permalinkpre' => INCLUDE_MASTODON_FEED_TEXT_PERMALINK_PRE,
          'text-permalinkpost' => INCLUDE_MASTODON_FEED_TEXT_PERMALINK_POST,
          'text-edited' => INCLUDE_MASTODON_FEED_TEXT_EDITED,
          'date-locale' => INCLUDE_MASTODON_FEED_DATE_LOCALE,
          'darkmode' => filter_var(esc_html(INCLUDE_MASTODON_FEED_DARKMODE), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE),
      ), array_change_key_case($atts, CASE_LOWER)
  );

  $atts['cache'] = filter_var( $atts['cache'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ? true : false;

  if(false === filter_var($atts['instance'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE)) {
    return error('missing configuration (instance)');
  }
  
  $feedType = null;
  if(false !== filter_var($atts['account'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE)) {
    $feedType = 'account';
  }
  else if(false !== filter_var($atts['tag'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE)) {
    $feedType = 'tag';
  }

  $isAuth = false;
  if(false !== filter_var($atts['auth'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE)) {
    $authConfig = get_auth_config($atts['auth']);
    if(!is_array($authConfig)) {
      return error(esc_html($authConfig));
    }
    if(normalize_instance($atts['instance']) !== $authConfig['instance']) {
      return error('auth reference "' . esc_html(sanitize_text_field($atts['auth'])) . '" is not configured for instance "' . esc_html(sanitize_text_field($atts['instance'])) . '"');
    }
    $isAuth = true;
  }

  if(null === $feedType) {
    return error($feedType . 'missing configuration (account id or tag)');
  }

  if('account' === $feedType) {
    $apiUrl = 'https://'.urlencode($atts['instance']).'/api/v1/accounts/'.rawurlencode($atts['account']).'/statuses';
  }
  else if('tag' === $feedType) {
    $apiUrl = 'https://'.urlencode($atts['instance']).'/api/v1/timelines/tag/'.urlencode($atts['tag']);
  }
  else {
    return error('unsupported type: ' . sanitize_text_field($feedType));
  }

  $getParams = [];
  if($atts['limit'] != 20 && $atts['limit'] > 0) {
    $getParams[] = 'limit=' . filter_var( $atts['limit'], FILTER_SANITIZE_NUMBER_INT );
  }
  if(false !== filter_var($atts['excludeboosts'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE)) {
    $getParams[] = 'exclude_reblogs=true';
  }
  if(false !== filter_var($atts['excludereplies'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE)) {
    $getParams[] = 'exclude_replies=true';
  }
  if(true === filter_var($atts['onlypinned'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE)) {
    $getParams[] = 'pinned=true';
  }
  if(true === filter_var($atts['onlymedia'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE)) {
    $getParams[] = 'only_media=true';
  }
  if(false !== filter_var($atts['tagged'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE)) {
    $getParams[] = 'tagged=' . filter_var( $atts['tagged'], FILTER_UNSAFE_RAW );
  }
  if(sizeof($getParams) > 0) {
    $apiUrl .= '?' . implode('&', $getParams);
  }
  if(true === $isAuth || true === $atts['cache']) {
    // the endpoint sanitizes both values, so sign the sanitized versions
    $feedUrl = sanitize_url($apiUrl);
    $feedAuth = true === $isAuth ? sanitize_text_field($atts['auth']) : '';
    $args = [
      'url' => rawurlencode($feedUrl),
      'sig' => sign_feed_url($feedUrl, $feedAuth),
    ];
    if(true === $isAuth) {
      $args['auth'] = rawurlencode($feedAuth);
    }
    $apiUrl = add_query_arg($args, get_rest_url(null, 'include-mastodon-feed/v1/feed'));
  }

  $apiUrl = esc_url( $apiUrl, ['http', 'https'], 'apicall' );
  if(empty($apiUrl)) {
    return 'only http and https urls supported';
  }

  // Fallback enqueue: guarantees the assets load wherever a feed is actually output,
  // including placements maybe_enqueue_assets() can't detect ahead of <head> (widgets,
  // archive loops, page builders, FSE templates). When the head enqueue already fired
  // these dedupe to a no-op; otherwise the assets load in the footer as before.
  wp_enqueue_style('include-mastodon-feed');
  wp_enqueue_script('include-mastodon-feed');

  $elemId = uniqid('include-mastodon-feed-');
  ob_start();
?>
  <script>
    window.addEventListener("load", () => {
      mastodonFeedLoad(
        "<?php echo $apiUrl; ?>",
        "<?php echo filter_var( $elemId, FILTER_UNSAFE_RAW ); ?>",
        {
          linkTarget: "<?php echo esc_js(filter_var( $atts['linktarget'], FILTER_UNSAFE_RAW )); ?>",
          showPreviewCards: <?php echo (filter_var( $atts['showpreviewcards'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ? "true" : "false"); ?>,
          excludeConversationStarters: <?php echo (filter_var( $atts['excludeconversationstarters'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ? "true" : "false"); ?>,
          excludeTags: <?php echo js_string( $atts['excludetags'] ); ?>,
          content: {
            hideStatusMeta: <?php echo (filter_var( $atts['hidestatusmeta'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ? "true" : "false"); ?>,
            hideDateTime: <?php echo (filter_var( $atts['hidedatetime'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ? "true" : "false"); ?>
          },
          images: {
            preserveImageAspectRatio: <?php echo (filter_var( $atts['preserveimageaspectratio'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ? "true" : "false"); ?>,
            size: "<?php echo ( "full" === $atts['imagesize'] ? "full" : "preview" ); ?>",
            link: "<?php echo ( "image" === $atts['imagelink'] ? "image" : "status" ); ?>",
          },
          text: {
            boosted: <?php echo js_string( $atts['text-boosted'] ); ?>,
            noStatuses: <?php echo js_string( $atts['text-nostatuses'] ); ?>,
            viewOnInstance: "<?php echo esc_js( $atts['text-viewoninstance'] ); ?>",
            showContent: <?php echo js_string( $atts['text-showcontent'] ); ?>,
            permalinkPre: <?php echo js_string( $atts['text-permalinkpre'] ); ?>,
            permalinkPost: <?php echo js_string( $atts['text-permalinkpost'] ); ?>,
            edited: <?php echo js_string( $atts['text-edited'] ); ?>,
          },
          localization: {
            date: {
              locale: "<?php echo esc_js( filter_var( $atts['date-locale'], FILTER_UNSAFE_RAW ) ); ?>",
              options: <?php echo filter_var( INCLUDE_MASTODON_FEED_DATE_OPTIONS, FILTER_UNSAFE_RAW ); ?>,
            }
          }
        }
      );
    });
  </script>
  <div class="include-mastodon-feed-wrapper"><ol class="include-mastodon-feed<?php echo (true == $atts['darkmode'] ? ' dark' : ''); ?>" id="<?php echo esc_attr( $elemId ); ?>"><li><?php echo esc_html( $atts['text-loading'] ); ?></li></ol></div>
<?php
  return ob_get_clean();
}
add_shortcode('include-mastodon-feed', __NAMESPACE__ . '\display_feed');
