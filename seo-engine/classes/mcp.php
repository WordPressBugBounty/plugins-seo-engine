<?php

class Meow_MWSEO_MCP {
  // Bulk tools walk posts in chunks this size, releasing the object cache between them
  // so memory stays flat whatever the size of the site.
  const BULK_CHUNK_SIZE = 50;

  private $core;
  private $api;

  public function __construct( $core ) {
    $this->core = $core;
    
    // Initialize everything on 'init' to ensure options are loaded
    add_action( 'init', array( $this, 'init' ), 20 );
  }
  
  public function init() {
    global $mwseo, $mwai;
    $this->api = $mwseo;

    // Only register MCP if enabled AND AI Engine is available
    if ( $this->core->get_option( 'mcp_support', false ) && isset( $mwai ) ) {
      // Register MCP tools
      add_filter( 'mwai_mcp_tools', array( $this, 'register_tools' ) );

      // Handle MCP tool execution
      add_filter( 'mwai_mcp_callback', array( $this, 'handle_tool_execution' ), 10, 4 );
    }
  }

  // Duplicate-title key: lowercase, no accents, punctuation as spaces, collapsed whitespace.
  private function normalize_title( $title ) {
    $title = mb_strtolower( remove_accents( $title ), 'UTF-8' );
    $title = (string) preg_replace( '/[^\p{L}\p{N}]+/u', ' ', $title );
    return trim( $title );
  }

  /**
   * Walk every post matching $query_args, one chunk at a time.
   *
   * The bulk tools used to run get_posts( [ 'posts_per_page' => -1 ] ) and hold every
   * WP_Post (post_content included) in memory at once. On sites with several hundred
   * posts that ended in a fatal and an empty HTTP 500, which killed the whole MCP
   * conversation for the client, not just the one tool.
   *
   * The ids are collected up front (they cost almost nothing to hold) and the posts are
   * then fetched one chunk at a time, so this stays at one query per chunk with the meta
   * cache primed by WP_Query, and the object cache is released between chunks. Fetching
   * by id rather than paginating also means the loop cannot drift or spin if something
   * filters the query.
   *
   * Any posts_per_page / offset in $query_args is ignored: this always walks them all.
   */
  private function each_post( $query_args ) {
    $post_ids = get_posts( array_merge( $query_args, [
      'posts_per_page' => -1,
      'fields' => 'ids'
    ] ) );

    foreach ( array_chunk( $post_ids, self::BULK_CHUNK_SIZE ) as $chunk ) {
      $posts = get_posts( array_merge( $query_args, [
        'post__in' => $chunk,
        'posts_per_page' => count( $chunk ),
        'orderby' => 'post__in'
      ] ) );

      foreach ( $posts as $post ) {
        yield $post;
      }

      $this->core->flush_runtime_cache();
    }
  }

  /**
   * The description a post falls back to when it has no custom SEO excerpt, without
   * running the content filter stack (see evaluate_effective_seo).
   *
   * Mirrors wp_trim_excerpt(): the manual excerpt wins, otherwise the raw content is
   * trimmed with the same excerpt_length / excerpt_more filters, so the length we
   * measure matches the excerpt the site actually outputs.
   */
  private function build_light_excerpt( $post ) {
    if ( !empty( $post->post_excerpt ) ) {
      return $post->post_excerpt;
    }
    $length = (int) apply_filters( 'excerpt_length', (int) _x( '55', 'excerpt_length' ) );
    $more = apply_filters( 'excerpt_more', ' [&hellip;]' );
    // wp_trim_words() strips the tags (and the block delimiter comments) for us.
    return wp_trim_words( strip_shortcodes( $post->post_content ), $length, $more );
  }

  /**
   * Evaluate the effective SEO quality of a post.
   * Returns info about both custom and auto-generated SEO, plus any issues detected.
   * This helps distinguish between "no custom SEO" vs "actually problematic SEO".
   *
   * The description falls back to build_light_excerpt() rather than get_the_excerpt(),
   * which renders blocks, shortcodes and embeds for every post it touches. That is fine
   * for a single post but it exhausted memory across a whole site, so all the bulk
   * tools share this lighter evaluation and report the same numbers.
   */
  private function evaluate_effective_seo( $post ) {
    $has_custom_title = (bool) get_post_meta( $post->ID, $this->core->meta_key_seo_title, true );
    $has_custom_desc = (bool) get_post_meta( $post->ID, $this->core->meta_key_seo_excerpt, true );

    $effective_title = $this->core->get_seo_title( $post );
    $effective_desc = $has_custom_desc ? $this->core->get_seo_excerpt( $post ) :
      $this->build_light_excerpt( $post );

    // Use display width instead of character count (CJK chars count as 2). Measured on
    // the decoded text, since that is what ends up in the SERP: a custom title kept as
    // "Cats &amp; Dogs" is 11 units wide, not 15.
    $title_width = $this->core->get_display_width( html_entity_decode( (string) $effective_title ) );
    $desc_width = $this->core->get_display_width( html_entity_decode( (string) $effective_desc ) );

    // Evaluate title quality (optimal: 30-75 display units)
    $title_issues = [];
    if ( $title_width < 30 ) {
      $title_issues[] = 'too_short';
    }
    if ( $title_width > 75 ) {
      $title_issues[] = 'too_long';
    }

    // Evaluate description quality (optimal: 80-160 display units)
    $desc_issues = [];
    if ( empty( $effective_desc ) || $desc_width < 80 ) {
      $desc_issues[] = 'too_short';
    }
    if ( $desc_width > 160 ) {
      $desc_issues[] = 'too_long';
    }

    return [
      'has_custom_title' => $has_custom_title,
      'has_custom_description' => $has_custom_desc,
      'effective_title' => $effective_title,
      'effective_description' => $effective_desc,
      'title_display_width' => $title_width,
      'description_display_width' => $desc_width,
      'title_issues' => $title_issues,
      'description_issues' => $desc_issues,
      'needs_attention' => !empty( $title_issues ) || !empty( $desc_issues )
    ];
  }

  public function register_tools( $tools ) {
    // IMPORTANT: When defining inputSchema with no properties, do NOT include an empty 
    // 'properties' => [] array. This can cause MCP parsers to fail silently. 
    // Either omit the properties key entirely or ensure at least one property exists.
    
    // SEO Title Operations
    $tools[] = [
      'name' => 'mwseo_get_seo_title',
      'description' => 'Get a post\'s SEO title, the one search engines show: the custom one when set, otherwise the generated default.',
      'category' => 'SEO Engine',
      'accessLevel' => 'read',
      'inputSchema' => [
        'type' => 'object',
        'properties' => [
          'post_id' => [
            'type' => 'integer',
            'description' => 'The WordPress post ID. You can get this from mwseo_search_posts, mwseo_get_post_by_slug, or other discovery tools.'
          ]
        ],
        'required' => ['post_id']
      ]
    ];

    $tools[] = [
      'name' => 'mwseo_set_seo_title',
      'description' => 'Set a post\'s custom SEO title for search engines. Aim for 50 to 60 characters.',
      'category' => 'SEO Engine',
      'accessLevel' => 'write',
      'inputSchema' => [
        'type' => 'object',
        'properties' => [
          'post_id' => [
            'type' => 'integer',
            'description' => 'The WordPress post ID to update'
          ],
          'title' => [
            'type' => 'string',
            'description' => 'The SEO title to set. Should be 50-60 characters for optimal display in search results. Include important keywords at the start.'
          ]
        ],
        'required' => ['post_id', 'title']
      ]
    ];

    // SEO Excerpt Operations
    $tools[] = [
      'name' => 'mwseo_get_seo_excerpt',
      'description' => 'Get a post\'s meta description: the custom one when set, otherwise the default excerpt.',
      'category' => 'SEO Engine',
      'accessLevel' => 'read',
      'inputSchema' => [
        'type' => 'object',
        'properties' => [
          'post_id' => [
            'type' => 'integer',
            'description' => 'The WordPress post ID'
          ]
        ],
        'required' => ['post_id']
      ]
    ];

    $tools[] = [
      'name' => 'mwseo_set_seo_excerpt',
      'description' => 'Set a post\'s meta description, shown under the title in search results. Aim for 80 to 160 characters.',
      'category' => 'SEO Engine',
      'accessLevel' => 'write',
      'inputSchema' => [
        'type' => 'object',
        'properties' => [
          'post_id' => [
            'type' => 'integer',
            'description' => 'The WordPress post ID to update'
          ],
          'excerpt' => [
            'type' => 'string',
            'description' => 'The meta description text. Should be 80-160 characters, compelling, and include target keywords naturally.'
          ]
        ],
        'required' => ['post_id', 'excerpt']
      ]
    ];

    $tools[] = [
      'name' => 'mwseo_set_seo_meta_bulk',
      'description' => 'Set the SEO title and/or meta description of several posts in one call, up to 100. Aim for titles of 50 to 60 characters and descriptions of 80 to 160. Returns the result of each post.',
      'category' => 'SEO Engine',
      'accessLevel' => 'write',
      'inputSchema' => [
        'type' => 'object',
        'properties' => [
          'items' => [
            'type' => 'array',
            'description' => 'Example: [{"post_id": 123, "title": "...", "excerpt": "..."}]. A title or excerpt left out is not changed.',
            'maxItems' => 100,
            'items' => [
              'type' => 'object',
              'properties' => [
                'post_id' => [ 'type' => 'integer', 'description' => 'The WordPress post ID to update' ],
                'title' => [ 'type' => 'string', 'description' => 'The SEO title to set' ],
                'excerpt' => [ 'type' => 'string', 'description' => 'The meta description to set' ]
              ],
              'required' => [ 'post_id' ]
            ]
          ]
        ],
        'required' => [ 'items' ]
      ]
    ];

    // SEO Score Operations
    $tools[] = [
      'name' => 'mwseo_get_seo_score',
      'description' => 'Get the stored SEO analysis of a post: score (0-100), status, the result of each test (a score, or "NA") and the issues found.',
      'category' => 'SEO Engine',
      'accessLevel' => 'read',
      'inputSchema' => [
        'type' => 'object',
        'properties' => [
          'post_id' => [
            'type' => 'integer',
            'description' => 'The WordPress post ID to analyze'
          ]
        ],
        'required' => ['post_id']
      ]
    ];
    
    $tools[] = [
      'name' => 'mwseo_do_seo_scan',
      'description' => 'Run a full SEO analysis of one post again (content, meta tags, readability, images, links) and return it. Use after changing the post.',
      'category' => 'SEO Engine',
      'accessLevel' => 'write',
      'inputSchema' => [
        'type' => 'object',
        'properties' => [
          'post_id' => [
            'type' => 'integer',
            'description' => 'The WordPress post ID to scan. This will perform a fresh analysis and update stored scores.'
          ]
        ],
        'required' => ['post_id']
      ]
    ];
    
    $tools[] = [
      'name' => 'mwseo_get_scored_posts',
      'description' => 'List analyzed posts with their SEO scores. Filters: post type and status.',
      'category' => 'SEO Engine',
      'accessLevel' => 'read',
      'inputSchema' => [
        'type' => 'object',
        'properties' => [
          'post_type' => [
            'type' => 'string',
            'description' => 'Filter by post type (e.g., "post", "page", "product"). Leave empty for all types.'
          ],
          'status' => [
            'type' => 'string',
            'description' => 'Filter by status: "ok" (good SEO), "error" (needs improvement), "skip" (skipped posts), or leave empty for all.'
          ],
          'limit' => [
            'type' => 'integer',
            'description' => 'Maximum number of results to return',
            'default' => 100
          ]
        ]
      ]
    ];

    // Insights
    $tools[] = [
      'name' => 'mwseo_get_insights',
      'description' => 'Get Google PageSpeed Insights for a post, tested as a phone: performance, Core Web Vitals, accessibility, best practices and technical SEO. Calls Google live and takes a few seconds.',
      'category' => 'SEO Engine',
      'accessLevel' => 'read',
      'inputSchema' => [
        'type' => 'object',
        'properties' => [
          'post_id' => [
            'type' => 'integer',
            'description' => 'The WordPress post ID to analyze. The post must be published and accessible publicly.'
          ]
        ],
        'required' => ['post_id']
      ]
    ];
    
    // Robots.txt Operations
    $tools[] = [
      'name' => 'mwseo_get_robots_txt',
      'description' => 'Get the site\'s robots.txt: the file when it exists, otherwise WordPress\'s default rules.',
      'category' => 'SEO Engine',
      'accessLevel' => 'read',
      'inputSchema' => [
        'type' => 'object'
      ]
    ];

    $tools[] = [
      'name' => 'mwseo_set_robots_txt',
      'description' => 'Replace the site\'s robots.txt. A wrong rule can block search engines from the whole site: keep "User-agent: *" and the "Sitemap:" line.',
      'category' => 'SEO Engine',
      'accessLevel' => 'write',
      'inputSchema' => [
        'type' => 'object',
        'properties' => [
          'content' => [
            'type' => 'string',
            'description' => 'The complete robots.txt content. Must follow robots.txt syntax with User-agent and Disallow/Allow directives. Include sitemap URL.'
          ]
        ],
        'required' => ['content']
      ]
    ];
    
    // Analytics Operations (Source-Agnostic)
    $tools[] = [
      'name' => 'mwseo_get_analytics_data',
      'description' => 'Get traffic from the analytics source set in SEO Engine (Google Analytics, Plausible, Matomo or Private Analytics). metric "summary" returns visitors, pageviews, sessions and bounce rate; metric "top_posts" returns the most visited content. Optional start_date, end_date (default: this month) and country.',
      'category' => 'SEO Engine',
      'accessLevel' => 'read',
      'inputSchema' => [
        'type' => 'object',
        'properties' => [
          'metric' => [
            'type' => 'string',
            'description' => 'Type of data to fetch: "summary" (traffic overview) or "top_posts" (most visited content)',
            'enum' => ['summary', 'top_posts']
          ],
          'start_date' => [
            'type' => 'string',
            'description' => 'Optional: Start date in YYYY-MM-DD format. Omit for current month.'
          ],
          'end_date' => [
            'type' => 'string',
            'description' => 'Optional: End date in YYYY-MM-DD format. Omit for current month.'
          ],
          'country' => [
            'type' => 'string',
            'description' => 'Optional: Filter by ISO country code ("US", "GB", "FR", etc.) or "all" for all countries. Only applies to top_posts metric and only works if the analytics source provides country data (Google Analytics, Plausible Analytics).'
          ],
          'limit' => [
            'type' => 'integer',
            'description' => 'Optional: Maximum posts to return when metric="top_posts". Default 20.',
            'default' => 20
          ]
        ],
        'required' => ['metric']
      ]
    ];

    $tools[] = [
      'name' => 'mwseo_get_post_analytics',
      'description' => 'Get the traffic of one post or page (visits, unique visitors, pageviews) from the configured analytics source. Optional date range, default this month.',
      'category' => 'SEO Engine',
      'accessLevel' => 'read',
      'inputSchema' => [
        'type' => 'object',
        'properties' => [
          'post_id' => [
            'type' => 'integer',
            'description' => 'The WordPress post ID to get analytics for.'
          ],
          'start_date' => [
            'type' => 'string',
            'description' => 'Optional: Start date in YYYY-MM-DD format. Omit for current month.'
          ],
          'end_date' => [
            'type' => 'string',
            'description' => 'Optional: End date in YYYY-MM-DD format. Omit for current month.'
          ]
        ],
        'required' => ['post_id']
      ]
    ];

    $tools[] = [
      'name' => 'mwseo_get_chatbot_visits',
      'description' => 'Get the people sent to the site by AI chatbots (ChatGPT, Claude, Perplexity, Gemini, Copilot...): somebody clicked a link in an answer. Returns the visits, the same number of days before to compare, each chatbot, and the pages they arrived on. Not the AI robots that read the site: use mwseo_bot_mix for those. The truth is higher: the apps of the chatbots often do not say where a visitor comes from. Works with Google Analytics, Plausible, Matomo and Private Analytics. Matomo gives the pages since its version 5.6.',
      'category' => 'SEO Engine',
      'accessLevel' => 'read',
      'inputSchema' => [
        'type' => 'object',
        'properties' => [
          'days' => [ 'type' => 'integer', 'description' => 'How many days, until today. Default 28, at most 365.' ],
          'limit' => [ 'type' => 'integer', 'description' => 'How many pages. Default 20, at most 100.' ]
        ],
        'required' => []
      ]
    ];

    $tools[] = [
      'name' => 'mwseo_get_analytics_top_countries',
      'description' => 'List the countries visitors come from, by traffic. Needs Google Analytics or Plausible; Private Analytics returns an error.',
      'category' => 'SEO Engine',
      'accessLevel' => 'read',
      'inputSchema' => [
        'type' => 'object'
      ]
    ];
    
    // Utility Tools
    $tools[] = [
      'name' => 'mwseo_get_post_by_slug',
      'description' => 'Find a post by its URL slug and return its ID, title and type.',
      'category' => 'SEO Engine',
      'accessLevel' => 'read',
      'inputSchema' => [
        'type' => 'object',
        'properties' => [
          'slug' => [
            'type' => 'string',
            'description' => 'The URL slug of the post (the part after the domain in the URL, without slashes)'
          ],
          'post_type' => [
            'type' => 'string',
            'description' => 'The WordPress post type to search in. Use "post" for blog posts, "page" for pages, "product" for WooCommerce products.',
            'default' => 'post'
          ]
        ],
        'required' => ['slug']
      ]
    ];

    $tools[] = [
      'name' => 'mwseo_bulk_seo_scan',
      'description' => 'Refresh the SEO scores of several posts with quick scans (existing AI results are kept). At most 20 posts per call, fewer on a slow site; the IDs left come back in "skipped". For a full AI analysis of one post, use mwseo_do_seo_scan.',
      'category' => 'SEO Engine',
      'accessLevel' => 'write',
      'inputSchema' => [
        'type' => 'object',
        'properties' => [
          'post_ids' => [
            'type' => 'array',
            'description' => 'Array of WordPress post IDs to scan, max 20 per call (those not scanned are returned in "skipped" for the next call). Example: [123, 456, 789]',
            'items' => [
              'type' => 'integer'
            ]
          ]
        ],
        'required' => ['post_ids']
      ]
    ];
    
    // Advanced SEO Tools
    $tools[] = [
      'name' => 'mwseo_get_posts_by_score_range',
      'description' => 'Find posts whose SEO score is within a range (0-39 poor, 40-69 needs work, 70+ good). Returns IDs, titles and scores.',
      'category' => 'SEO Engine',
      'accessLevel' => 'read',
      'inputSchema' => [
        'type' => 'object',
        'properties' => [
          'min_score' => [
            'type' => 'integer',
            'description' => 'Minimum SEO score (0-100). For example, use 0 to find worst posts, or 40 to find mediocre posts.',
            'minimum' => 0,
            'maximum' => 100
          ],
          'max_score' => [
            'type' => 'integer',
            'description' => 'Maximum SEO score (0-100). For example, use 39 for poor posts, or 100 for all posts above minimum.',
            'minimum' => 0,
            'maximum' => 100
          ]
        ],
        'required' => ['min_score', 'max_score']
      ]
    ];

    $tools[] = [
      'name' => 'mwseo_get_posts_missing_seo',
      'description' => 'Find posts with no custom SEO title or description. Their generated values are often fine: for posts with a real problem, use mwseo_get_posts_needing_seo.',
      'category' => 'SEO Engine',
      'accessLevel' => 'read',
      'inputSchema' => [
        'type' => 'object',
        'properties' => [
          'post_type' => [
            'type' => 'string',
            'description' => 'Filter by post type: "post", "page", "product", etc. Leave empty to search all post types.',
            'default' => ''
          ],
          'limit' => [
            'type' => 'integer',
            'description' => 'Maximum number of results to return',
            'default' => 50
          ]
        ]
      ]
    ];

    $tools[] = [
      'name' => 'mwseo_get_posts_needing_seo',
      'description' => 'Find posts whose effective SEO title or description (custom or generated) is too short or too long: titles outside 30-75 and descriptions outside 80-160 of display width (CJK characters count as 2).',
      'category' => 'SEO Engine',
      'accessLevel' => 'read',
      'inputSchema' => [
        'type' => 'object',
        'properties' => [
          'post_type' => [
            'type' => 'string',
            'description' => 'Filter by post type: "post", "page", "product", etc. Leave empty to search all post types.',
            'default' => ''
          ],
          'issue_type' => [
            'type' => 'string',
            'description' => 'Filter by issue type: "title" for title issues only, "description" for description issues only, "any" for either (default).',
            'default' => 'any'
          ],
          'limit' => [
            'type' => 'integer',
            'description' => 'Maximum number of results to return',
            'default' => 50
          ]
        ]
      ]
    ];

    $tools[] = [
      'name' => 'mwseo_search_posts',
      'description' => 'Search published posts by title or content. With several words, posts must have all of them, in any place. Returns IDs, titles, permalinks and SEO scores.',
      'category' => 'SEO Engine',
      'accessLevel' => 'read',
      'inputSchema' => [
        'type' => 'object',
        'properties' => [
          'search_term' => [
            'type' => 'string',
            'description' => 'One or more words, separated by spaces'
          ],
          'post_type' => [
            'type' => 'string',
            'description' => 'Filter by post type like "post", "page", etc. Leave empty to search all types.',
            'default' => ''
          ],
          'limit' => [
            'type' => 'integer',
            'description' => 'Maximum number of results to return',
            'default' => 20
          ]
        ],
        'required' => ['search_term']
      ]
    ];

    $tools[] = [
      'name' => 'mwseo_get_recent_posts',
      'description' => 'List posts published in the last N days, with their SEO score and whether an SEO title and description are set.',
      'category' => 'SEO Engine',
      'accessLevel' => 'read',
      'inputSchema' => [
        'type' => 'object',
        'properties' => [
          'days' => [
            'type' => 'integer',
            'description' => 'Number of days to look back. Default is 7 (last week).',
            'default' => 7
          ],
          'post_type' => [
            'type' => 'string',
            'description' => 'Filter by post type like "post" or "page"',
            'default' => 'post'
          ]
        ]
      ]
    ];

    $tools[] = [
      'name' => 'mwseo_generate_sitemap_preview',
      'description' => 'Preview the URLs the XML sitemap would contain, with last modified dates and post types. Nothing is written.',
      'category' => 'SEO Engine',
      'accessLevel' => 'read',
      'inputSchema' => [
        'type' => 'object',
        'properties' => [
          'post_type' => [
            'type' => 'string',
            'description' => 'Filter by specific post type like "post" or "page", or leave empty to preview all types',
            'default' => ''
          ],
          'limit' => [
            'type' => 'integer',
            'description' => 'Maximum number of URLs to include in preview',
            'default' => 100
          ]
        ]
      ]
    ];

    $tools[] = [
      'name' => 'mwseo_check_duplicate_titles',
      'description' => 'Find published content of every public post type whose titles collide. Compares the title actually used (custom SEO title, else post title), ignoring case, spacing, punctuation and accents. Returns groups marked "exact" or "similar", each post with its title, type and source.',
      'category' => 'SEO Engine',
      'accessLevel' => 'read',
      'inputSchema' => [
        'type' => 'object'
      ]
    ];

    $tools[] = [
      'name' => 'mwseo_get_seo_statistics',
      'description' => 'Get site-wide SEO statistics: total posts, average score, score distribution, how many posts have custom SEO, and "posts_needing_attention" (title or description too short or too long). A low custom rate is fine when the generated titles are good.',
      'category' => 'SEO Engine',
      'accessLevel' => 'read',
      'inputSchema' => [
        'type' => 'object'
      ]
    ];

    // AI Keywords
    $tools[] = [
      'name' => 'mwseo_get_ai_keywords',
      'description' => 'Get the target topics (AI keywords) of a post. They are internal to SEO Engine, not WordPress tags or categories.',
      'category' => 'SEO Engine',
      'accessLevel' => 'read',
      'inputSchema' => [
        'type' => 'object',
        'properties' => [
          'post_id' => [
            'type' => 'integer',
            'description' => 'The WordPress post ID'
          ]
        ],
        'required' => ['post_id']
      ]
    ];

    $tools[] = [
      'name' => 'mwseo_set_ai_keywords',
      'description' => 'Set the target topics (AI keywords) of a post. They guide the AI when it writes the SEO title, description, slug and internal link suggestions; they are not shown on the site and do not change the SEO score.',
      'category' => 'SEO Engine',
      'accessLevel' => 'write',
      'inputSchema' => [
        'type' => 'object',
        'properties' => [
          'post_id' => [
            'type' => 'integer',
            'description' => 'The WordPress post ID'
          ],
          'keywords' => [
            'type' => 'array',
            'description' => 'Array of keyword strings (e.g., ["machine learning", "artificial intelligence", "neural networks"]). Usually 3-5 keywords work best.',
            'items' => [
              'type' => 'string'
            ]
          ]
        ],
        'required' => ['post_id', 'keywords']
      ]
    ];

    // Bot Analytics - Advanced Tools
    $tools[] = [
      'name' => 'mwseo_query_bot_traffic',
      'description' => 'Query AI bot traffic: totals and a timeline, by bot, post and period (for example ClaudeBot on one page this month, grouped by day).',
      'category' => 'SEO Engine',
      'accessLevel' => 'read',
      'inputSchema' => [
        'type' => 'object',
        'properties' => [
          'start_date' => [
            'type' => 'string',
            'description' => 'Start date in YYYY-MM-DD format. Defaults to 30 days ago if omitted. Example: "2025-10-01"'
          ],
          'end_date' => [
            'type' => 'string',
            'description' => 'End date in YYYY-MM-DD format. Defaults to today if omitted. Example: "2025-10-23"'
          ],
          'post_id' => [
            'type' => 'integer',
            'description' => 'Optional: Filter by specific post ID to see bot traffic for a single post. Omit to see site-wide traffic.'
          ],
          'bot_name' => [
            'type' => 'string',
            'description' => 'Optional: Filter by specific bot name (e.g., "GPTBot", "ClaudeBot", "Google-Extended", "PerplexityBot"). Omit to see all bots. Case-sensitive exact match.'
          ],
          'bot_type' => [
            'type' => 'string',
            'description' => 'Optional: Filter by bot category. "ai" = AI assistants, trainers and answer engines (GPTBot, ClaudeBot, PerplexityBot, Google-Extended...); "search" = classic search-index crawlers (Googlebot family, bingbot); "all" = no filter. One call replaces summing per-bot queries by hand.',
            'enum' => ['ai', 'search', 'all']
          ],
          'group_by' => [
            'type' => 'string',
            'description' => 'Optional: Time grouping for trend analysis. Options: "hour" (hourly breakdown), "day" (daily breakdown - most common), "week" (weekly aggregates), "month" (monthly aggregates). Omit for aggregates only without timeline.',
            'enum' => ['hour', 'day', 'week', 'month']
          ],
          'metric' => [
            'type' => 'string',
            'description' => 'Metric to track in time-series. Options: "visits" (count of bot visits - default), "unique_posts" (number of different posts visited per period). Only relevant when group_by is specified.',
            'default' => 'visits',
            'enum' => ['visits', 'unique_posts']
          ]
        ]
      ]
    ];

    $tools[] = [
      'name' => 'mwseo_rank_posts_for_bots',
      'description' => 'Rank posts by AI bot visits, most or least visited. Filters: bot, post type, minimum visits.',
      'category' => 'SEO Engine',
      'accessLevel' => 'read',
      'inputSchema' => [
        'type' => 'object',
        'properties' => [
          'order' => [
            'type' => 'string',
            'description' => 'Ranking order: "most" returns highest-traffic posts first (popular content), "least" returns lowest-traffic posts first (neglected content). Default is "most".',
            'default' => 'most',
            'enum' => ['most', 'least']
          ],
          'limit' => [
            'type' => 'integer',
            'description' => 'Maximum number of posts to return. Default is 20, useful for quick overviews. Set higher (e.g., 50-100) for comprehensive audits.',
            'default' => 20
          ],
          'min_visits' => [
            'type' => 'integer',
            'description' => 'Minimum visit threshold. Only return posts with at least this many bot visits. Default 0 shows all posts. Use 1+ when order="least" to exclude completely unvisited posts.',
            'default' => 0
          ],
          'bot_name' => [
            'type' => 'string',
            'description' => 'Optional: Filter by specific bot (e.g., "ClaudeBot") to see which posts that bot prefers. Omit to consider all bots.'
          ],
          'post_type' => [
            'type' => 'string',
            'description' => 'Optional: Filter by WordPress post type (e.g., "post", "page", "product"). Useful for analyzing specific content types. Omit to include all post types.'
          ],
          'days' => [
            'type' => 'integer',
            'description' => 'Number of days to look back from today. Default 30 (last month). Use 7 for weekly trends, 90 for quarterly analysis, etc.',
            'default' => 30
          ]
        ]
      ]
    ];

    $tools[] = [
      'name' => 'mwseo_bot_profile',
      'description' => 'Profile one AI bot: headline numbers, its most visited posts, visits per day and spikes compared with the previous period.',
      'category' => 'SEO Engine',
      'accessLevel' => 'read',
      'inputSchema' => [
        'type' => 'object',
        'properties' => [
          'bot_name' => [
            'type' => 'string',
            'description' => 'Name of the bot to analyze (e.g., "GPTBot", "ClaudeBot", "Google-Extended"). Must match exactly. This is the primary identifier for the bot whose profile you want to see.'
          ],
          'start_date' => [
            'type' => 'string',
            'description' => 'Analysis period start date in YYYY-MM-DD format. Defaults to 30 days ago. The tool automatically compares against an equal prior period for anomaly detection.'
          ],
          'end_date' => [
            'type' => 'string',
            'description' => 'Analysis period end date in YYYY-MM-DD format. Defaults to today. Combined with start_date to define the analysis window.'
          ]
        ],
        'required' => ['bot_name']
      ]
    ];

    $tools[] = [
      'name' => 'mwseo_compare_bot_periods',
      'description' => 'Compare AI bot traffic between two periods: percent changes, trend, and the posts that moved the most.',
      'category' => 'SEO Engine',
      'accessLevel' => 'read',
      'inputSchema' => [
        'type' => 'object',
        'properties' => [
          'period1_start' => [
            'type' => 'string',
            'description' => 'Period 1 start date in YYYY-MM-DD format. Default is 60 days ago. This is your baseline/comparison period (e.g., "last month").'
          ],
          'period1_end' => [
            'type' => 'string',
            'description' => 'Period 1 end date in YYYY-MM-DD format. Default is 31 days ago. Should be before period2 for meaningful comparison.'
          ],
          'period2_start' => [
            'type' => 'string',
            'description' => 'Period 2 start date in YYYY-MM-DD format. Default is 30 days ago. This is your current/recent period (e.g., "this month").'
          ],
          'period2_end' => [
            'type' => 'string',
            'description' => 'Period 2 end date in YYYY-MM-DD format. Default is today. Marks the end of the period you\'re analyzing.'
          ],
          'bot_name' => [
            'type' => 'string',
            'description' => 'Optional: Filter comparison to a specific bot (e.g., "ClaudeBot"). Omit to compare all bot traffic across periods.'
          ],
          'post_id' => [
            'type' => 'integer',
            'description' => 'Optional: Filter comparison to a specific post ID. Useful for tracking "did bot traffic to this post increase after I updated it?". Omit for site-wide comparison.'
          ]
        ]
      ]
    ];

    $tools[] = [
      'name' => 'mwseo_bot_mix',
      'description' => 'Show how AI bot traffic is split between crawlers, in percentages, and which bots are new (absent in the previous 30 days).',
      'category' => 'SEO Engine',
      'accessLevel' => 'read',
      'inputSchema' => [
        'type' => 'object',
        'properties' => [
          'start_date' => [
            'type' => 'string',
            'description' => 'Analysis period start date in YYYY-MM-DD format. Defaults to 30 days ago. Defines the window for calculating distribution percentages.'
          ],
          'end_date' => [
            'type' => 'string',
            'description' => 'Analysis period end date in YYYY-MM-DD format. Defaults to today.'
          ],
          'post_type' => [
            'type' => 'string',
            'description' => 'Optional: Segment distribution by post type (e.g., "post", "page", "product"). Useful for questions like "Which bots prefer my product pages vs blog posts?". Omit for site-wide mix.'
          ]
        ]
      ]
    ];

    // Magic Fix / Issues
    $tools[] = [
      'name' => 'mwseo_get_issues',
      'description' => 'Get SEO issues. With post_id: the failed tests of that post, with scores and severity. Without: the most common failing tests across the site, as of the last scan of each post; the dates and "posts_changed_since_scan" tell how fresh the counts are.',
      'category' => 'SEO Engine',
      'accessLevel' => 'read',
      'inputSchema' => [
        'type' => 'object',
        'properties' => [
          'post_id' => [
            'type' => 'integer',
            'description' => 'Optional. The WordPress post ID for a per-post breakdown. Omit for a site-wide aggregate.'
          ],
          'sample_size' => [
            'type' => 'integer',
            'description' => 'Site-wide mode only. Maximum number of scanned posts to aggregate over. Default 5000.',
            'default' => 5000
          ]
        ]
      ]
    ];

    $tools[] = [
      'name' => 'mwseo_suggest_seo_title',
      'description' => 'Write SEO title candidates for a post with AI (3 by default). Optional target_query steers them toward a search the page already ranks for. Apply one with mwseo_set_seo_title. Requires AI Engine.',
      'category' => 'SEO Engine',
      'accessLevel' => 'read',
      'inputSchema' => [
        'type' => 'object',
        'properties' => [
          'post_id' => [
            'type' => 'integer',
            'description' => 'The post ID to suggest titles for.'
          ],
          'target_query' => [
            'type' => 'string',
            'description' => 'Optional. A search query the page should rank for. Candidates will naturally include this phrasing.'
          ],
          'count' => [
            'type' => 'integer',
            'description' => 'Number of candidate titles to return. Default 3, max 10.',
            'default' => 3
          ]
        ],
        'required' => [ 'post_id' ]
      ]
    ];

    $tools[] = [
      'name' => 'mwseo_suggest_seo_excerpt',
      'description' => 'Write meta description candidates for a post with AI (3 by default). Optional target_query steers them toward a search the page already ranks for. Apply one with mwseo_set_seo_excerpt. Requires AI Engine.',
      'category' => 'SEO Engine',
      'accessLevel' => 'read',
      'inputSchema' => [
        'type' => 'object',
        'properties' => [
          'post_id' => [
            'type' => 'integer',
            'description' => 'The post ID to suggest meta descriptions for.'
          ],
          'target_query' => [
            'type' => 'string',
            'description' => 'Optional. A search query the page should rank for. Candidates will naturally include this phrasing.'
          ],
          'count' => [
            'type' => 'integer',
            'description' => 'Number of candidates to return. Default 3, max 10.',
            'default' => 3
          ]
        ],
        'required' => [ 'post_id' ]
      ]
    ];

    $tools[] = [
      'name' => 'mwseo_get_orphan_pages',
      'description' => 'Find published posts that no menu and no text of another post links to. Lists made when a page is shown (blog page, categories, Query Loop) are not counted. By default only posts of 300 words or more; up to 2000 candidates are scanned per call.',
      'category' => 'SEO Engine',
      'accessLevel' => 'read',
      'inputSchema' => [
        'type' => 'object',
        'properties' => [
          'post_type' => [
            'type' => 'string',
            'description' => 'Post type to scan. Defaults to "post".',
            'default' => 'post'
          ],
          'lang' => [
            'type' => 'string',
            'description' => 'Optional. Polylang language slug (e.g. "en", "fr", "ja"). Only effective if Polylang is active.'
          ],
          'created_after' => [
            'type' => 'string',
            'description' => 'Optional. ISO date (YYYY-MM-DD). Only consider posts created on or after this date. Useful to skip very old content.'
          ],
          'min_word_count' => [
            'type' => 'integer',
            'description' => 'Skip posts below this word count. Default 300 (substantive posts only). CJK content is estimated via character count.',
            'default' => 300
          ],
          'limit' => [
            'type' => 'integer',
            'description' => 'Maximum number of orphans to return, sorted by word count desc. Default 50, max 500.',
            'default' => 50
          ]
        ]
      ]
    ];

    $tools[] = [
      'name' => 'mwseo_suggest_internal_links',
      'description' => 'Suggest posts worth linking to from a post (post_id) or a draft (draft_content): AI-ranked candidates, each with an excerpt. Takes 5 to 15 seconds. For where to place a link, call mwseo_generate_internal_link_placements with the chosen target. Requires Pro and AI Engine.',
      'category' => 'SEO Engine',
      'accessLevel' => 'read',
      'inputSchema' => [
        'type' => 'object',
        'properties' => [
          'post_id' => [
            'type' => 'integer',
            'description' => 'WordPress post ID of an existing post. Either this OR draft_content must be provided.'
          ],
          'draft_content' => [
            'type' => 'object',
            'description' => 'Draft payload for unsaved content (use during drafting before publish). Either this OR post_id must be provided.',
            'properties' => [
              'title' => [ 'type' => 'string', 'description' => 'Draft title' ],
              'content' => [ 'type' => 'string', 'description' => 'Draft body (HTML or plain text)' ],
              'post_type' => [ 'type' => 'string', 'description' => 'Optional. Defaults to "post".', 'default' => 'post' ]
            ],
            'required' => [ 'title', 'content' ]
          ],
          'max_candidates' => [
            'type' => 'integer',
            'description' => 'Maximum candidates returned. Default 10, max 10.',
            'default' => 10
          ]
        ]
      ]
    ];

    $tools[] = [
      'name' => 'mwseo_generate_internal_link_placements',
      'description' => 'For a source post or draft and ONE target post, propose where to place the link: {search, replace, reason} suggestions ready to apply. Takes 5 to 10 seconds. Call after mwseo_suggest_internal_links. Requires Pro and AI Engine.',
      'category' => 'SEO Engine',
      'accessLevel' => 'read',
      'inputSchema' => [
        'type' => 'object',
        'properties' => [
          'post_id' => [
            'type' => 'integer',
            'description' => 'Source post ID. Either this OR draft_content must be provided.'
          ],
          'draft_content' => [
            'type' => 'object',
            'description' => 'Draft source payload. Either this OR post_id must be provided.',
            'properties' => [
              'title' => [ 'type' => 'string' ],
              'content' => [ 'type' => 'string' ],
              'post_type' => [ 'type' => 'string', 'default' => 'post' ]
            ],
            'required' => [ 'title', 'content' ]
          ],
          'target_post_id' => [
            'type' => 'integer',
            'description' => 'Target post ID (from a candidate returned by mwseo_suggest_internal_links).'
          ]
        ],
        'required' => [ 'target_post_id' ]
      ]
    ];

    // Google Search Console (Pro)
    $tools[] = [
      'name' => 'mwseo_gsc_status',
      'description' => 'Check the Google Search Console connection: connected or not, the selected property, the available properties, and the sign-in URL when not connected. Call it before any other mwseo_gsc_ tool. Requires Pro.',
      'category' => 'SEO Engine',
      'accessLevel' => 'read',
      'inputSchema' => [ 'type' => 'object' ]
    ];

    $tools[] = [
      'name' => 'mwseo_gsc_quick_wins',
      'description' => 'Find Search Console opportunities in four groups: close to first page (ranking 5 to 15 with many impressions), title and meta (many impressions, low CTR), AI Overview suspects (top 5 with a very low CTR) and hidden gems (high CTR, few impressions). Each one comes with a recommended action, the next tool to run and an estimated click gain. Requires Pro and a connected GSC property.',
      'category' => 'SEO Engine',
      'accessLevel' => 'read',
      'inputSchema' => [
        'type' => 'object',
        'properties' => [
          'days' => [
            'type' => 'integer',
            'description' => 'Lookback window in days. Default 28, max 90.',
            'default' => 28
          ],
          'min_impressions' => [
            'type' => 'integer',
            'description' => 'Ignore queries with fewer impressions than this in the period (noise filter). Default 50.',
            'default' => 50
          ],
          'limit_per_category' => [
            'type' => 'integer',
            'description' => 'Maximum opportunities returned per category. Default 5, max 50.',
            'default' => 5
          ],
          'property' => [
            'type' => 'string',
            'description' => 'Optional. Override the active Search Console property (use the siteUrl from mwseo_gsc_status). Use this for multi-domain Polylang/WPML setups to query a specific language site.'
          ]
        ]
      ]
    ];

    $tools[] = [
      'name' => 'mwseo_gsc_ai_performance',
      'description' => 'Get Google\'s own numbers for AI Overviews and AI Mode (counted together): clicks, impressions, CTR, share of all search impressions, trend, and the pages shown the most in them. Google gives no query and no position for these. Requires Pro and a connected GSC property.',
      'category' => 'SEO Engine',
      'accessLevel' => 'read',
      'inputSchema' => [
        'type' => 'object',
        'properties' => [
          'days' => [ 'type' => 'integer', 'description' => 'Lookback window in days, 7 to 90. Default 28.', 'default' => 28 ],
          'limit' => [ 'type' => 'integer', 'description' => 'Max pages to return. Default 25, max 100.', 'default' => 25 ],
          'property' => [ 'type' => 'string', 'description' => 'Optional. Override the active Search Console property (siteUrl from mwseo_gsc_status).' ]
        ]
      ]
    ];

    $tools[] = [
      'name' => 'mwseo_gsc_ai_overview_suspects',
      'description' => 'Estimate, query by query, where an AI Overview may be taking clicks (Google\'s real AI numbers, by page, are in mwseo_gsc_ai_performance). List queries where the site ranks in the top 5 but gets under 35% of the clicks expected at that position, the usual sign of a Google AI Overview answering in its place. Requires Pro and a connected GSC property.',
      'category' => 'SEO Engine',
      'accessLevel' => 'read',
      'inputSchema' => [
        'type' => 'object',
        'properties' => [
          'days' => [
            'type' => 'integer',
            'description' => 'Lookback window in days. Default 28, max 90.',
            'default' => 28
          ],
          'min_impressions' => [
            'type' => 'integer',
            'description' => 'Ignore queries with fewer impressions than this in the period (noise filter). Default 50.',
            'default' => 50
          ],
          'limit_per_category' => [
            'type' => 'integer',
            'description' => 'Maximum suspects returned. Default 5, max 50.',
            'default' => 5
          ],
          'property' => [
            'type' => 'string',
            'description' => 'Optional. Override the active Search Console property (use the siteUrl from mwseo_gsc_status).'
          ]
        ]
      ]
    ];

    $tools[] = [
      'name' => 'mwseo_gsc_site_pulse',
      'description' => 'Get the site\'s Search Console totals for a period (clicks, impressions, average position, CTR) and the change from the previous period. Requires Pro and a connected GSC property.',
      'category' => 'SEO Engine',
      'accessLevel' => 'read',
      'inputSchema' => [
        'type' => 'object',
        'properties' => [
          'days' => [
            'type' => 'integer',
            'description' => 'Period length in days. The prior comparison period is the same length immediately before. Default 28.',
            'default' => 28
          ],
          'property' => [
            'type' => 'string',
            'description' => 'Optional. Override the active property (siteUrl). For multi-domain setups.'
          ]
        ]
      ]
    ];

    $tools[] = [
      'name' => 'mwseo_gsc_weekly_digest',
      'description' => 'Get a Search Console digest in one call: site totals and trends, the top opportunity of each Quick Wins group, the pages that moved the most, and queries that appeared this period. Requires Pro and a connected GSC property.',
      'category' => 'SEO Engine',
      'accessLevel' => 'read',
      'inputSchema' => [
        'type' => 'object',
        'properties' => [
          'days' => [
            'type' => 'integer',
            'description' => 'Period length in days. The prior comparison period is the same length immediately before. Default 7 (one week).',
            'default' => 7
          ],
          'property' => [
            'type' => 'string',
            'description' => 'Optional. Override the active property (siteUrl). For multi-domain setups.'
          ]
        ]
      ]
    ];

    $tools[] = [
      'name' => 'mwseo_gsc_post_pulse',
      'description' => 'Get the Search Console figures of one post: a one-line summary, its top queries, and clicks, impressions and position compared with the previous period. Requires Pro and a connected GSC property.',
      'category' => 'SEO Engine',
      'accessLevel' => 'read',
      'inputSchema' => [
        'type' => 'object',
        'properties' => [
          'post_id' => [
            'type' => 'integer',
            'description' => 'The WordPress post ID to inspect.'
          ],
          'days' => [
            'type' => 'integer',
            'description' => 'Current period length in days (the prior comparison period is the same length immediately before). Default 28.',
            'default' => 28
          ],
          'property' => [
            'type' => 'string',
            'description' => 'Optional. Override the active Search Console property (siteUrl). For multi-domain setups.'
          ],
          'debug' => [
            'type' => 'boolean',
            'description' => 'Optional. If true, include a _debug block in the response (code version + actual date windows queried). For verifying deployments and diagnosing empty-period issues.',
            'default' => false
          ]
        ],
        'required' => [ 'post_id' ]
      ]
    ];

    $tools[] = [
      'name' => 'mwseo_gsc_top_queries',
      'description' => 'List the top search queries from Search Console (clicks, impressions, CTR, position), for the site or for one page or country. For opportunities, use mwseo_gsc_quick_wins. Requires Pro and a connected GSC property.',
      'category' => 'SEO Engine',
      'accessLevel' => 'read',
      'inputSchema' => [
        'type' => 'object',
        'properties' => [
          'days' => [ 'type' => 'integer', 'description' => 'Lookback window in days. Default 28.', 'default' => 28 ],
          'limit' => [ 'type' => 'integer', 'description' => 'Max queries to return. Default 25, max 1000.', 'default' => 25 ],
          'page_url' => [ 'type' => 'string', 'description' => 'Optional. Full URL of a single page to scope the queries to.' ],
          'country' => [ 'type' => 'string', 'description' => 'Optional. ISO 3-letter country code (e.g. "usa", "fra", "jpn").' ],
          'property' => [ 'type' => 'string', 'description' => 'Optional. Override the active Search Console property (siteUrl). For multi-domain setups.' ]
        ]
      ]
    ];

    $tools[] = [
      'name' => 'mwseo_gsc_top_pages',
      'description' => 'List the top pages by clicks from Search Console (clicks, impressions, CTR, position), each matched to its post when there is one. Requires Pro and a connected GSC property.',
      'category' => 'SEO Engine',
      'accessLevel' => 'read',
      'inputSchema' => [
        'type' => 'object',
        'properties' => [
          'days' => [ 'type' => 'integer', 'description' => 'Lookback window in days. Default 28.', 'default' => 28 ],
          'limit' => [ 'type' => 'integer', 'description' => 'Max pages to return. Default 25, max 1000.', 'default' => 25 ],
          'property' => [ 'type' => 'string', 'description' => 'Optional. Override the active Search Console property (siteUrl). For multi-domain setups.' ]
        ]
      ]
    ];

    $tools[] = [
      'name' => 'mwseo_gsc_set_property',
      'description' => 'Choose the Search Console property to query, for example "https://example.com/" or "sc-domain:example.com". See mwseo_gsc_status for the list. Requires Pro and a connected GSC property.',
      'category' => 'SEO Engine',
      'accessLevel' => 'write',
      'inputSchema' => [
        'type' => 'object',
        'properties' => [
          'property' => [ 'type' => 'string', 'description' => 'The siteUrl from mwseo_gsc_status available_properties.' ]
        ],
        'required' => [ 'property' ]
      ]
    ];

    // Post Management
    $tools[] = [
      'name' => 'mwseo_skip_post',
      'description' => 'Exclude a post from SEO analysis, scoring and reports.',
      'category' => 'SEO Engine',
      'accessLevel' => 'write',
      'inputSchema' => [
        'type' => 'object',
        'properties' => [
          'post_id' => [
            'type' => 'integer',
            'description' => 'The WordPress post ID to skip'
          ],
          'skip' => [
            'type' => 'boolean',
            'description' => 'True to skip the post, false to un-skip it',
            'default' => true
          ]
        ],
        'required' => ['post_id']
      ]
    ];

    // Redirections
    if ( $this->core->get_option( 'redirects_enabled', false ) ) {
      $redirect_fields = [
        'source_url' => [ 'type' => 'string', 'description' => 'Path to redirect from, like /old-page. A full URL on this site works too. With match_type regex, the regular expression.' ],
        'target_url' => [ 'type' => 'string', 'description' => 'Where visitors go: a path like /new-page, or a full URL. Not needed with status_code 410.' ],
        'status_code' => [ 'type' => 'integer', 'enum' => [ 301, 302, 307, 308, 410 ], 'description' => 'HTTP status. 410 means gone, without a target. New redirects default to 301.' ],
        'match_type' => [ 'type' => 'string', 'enum' => [ 'exact', 'regex' ], 'description' => 'New redirects default to exact. Regex requires Pro.' ],
        'enabled' => [ 'type' => 'boolean', 'description' => 'New redirects are enabled by default.' ],
        'notes' => [ 'type' => 'string', 'description' => 'Why this redirect exists.' ]
      ];

      $tools[] = [
        'name' => 'mwseo_list_redirects',
        'description' => 'List or search the redirects, with their id, target, status and hits.',
        'category' => 'SEO Engine',
        'accessLevel' => 'read',
        'inputSchema' => [
          'type' => 'object',
          'properties' => [
            'search' => [ 'type' => 'string', 'description' => 'Text to find in the source, target or notes.' ],
            'enabled' => [ 'type' => 'boolean', 'description' => 'Only enabled (true) or disabled (false) redirects.' ],
            'sort' => [ 'type' => 'string', 'enum' => [ 'created_at', 'updated_at', 'last_hit', 'hits', 'source_url', 'status_code' ], 'default' => 'created_at' ],
            'order' => [ 'type' => 'string', 'enum' => [ 'ASC', 'DESC' ], 'default' => 'DESC' ],
            'page' => [ 'type' => 'integer', 'default' => 1 ],
            'limit' => [ 'type' => 'integer', 'description' => 'Per page, max 200.', 'default' => 50 ]
          ]
        ]
      ];

      $tools[] = [
        'name' => 'mwseo_add_redirect',
        'description' => 'Create a redirect. If the target is itself redirected, the result has a warning and the final URL as suggested_target.',
        'category' => 'SEO Engine',
        'accessLevel' => 'write',
        'inputSchema' => [
          'type' => 'object',
          'properties' => $redirect_fields,
          'required' => [ 'source_url' ]
        ]
      ];

      $tools[] = [
        'name' => 'mwseo_update_redirect',
        'description' => 'Change a redirect: only the fields you pass are modified. If the target is itself redirected, the result has a warning and the final URL as suggested_target.',
        'category' => 'SEO Engine',
        'accessLevel' => 'write',
        'inputSchema' => [
          'type' => 'object',
          'properties' => [ 'id' => [ 'type' => 'integer', 'description' => 'The redirect ID, from mwseo_list_redirects.' ] ] + $redirect_fields,
          'required' => [ 'id' ]
        ]
      ];

      $tools[] = [
        'name' => 'mwseo_delete_redirect',
        'description' => 'Delete a redirect for good and return what it was. To only pause it, use mwseo_update_redirect with enabled false.',
        'category' => 'SEO Engine',
        'accessLevel' => 'write',
        'inputSchema' => [
          'type' => 'object',
          'properties' => [ 'id' => [ 'type' => 'integer', 'description' => 'The redirect ID, from mwseo_list_redirects.' ] ],
          'required' => [ 'id' ]
        ]
      ];
    }

    // AI Visibility (Pro) — how brands/products are recommended by AI assistants.
    $aiVisibility = $this->core->ai_visibility();
    if ( $aiVisibility && $aiVisibility->is_enabled() ) {
      $tools[] = [
        'name' => 'mwseo_ai_visibility_brands',
        'description' => 'List the brands or products tracked by AI Visibility: score (0-100), rank on each AI provider, number of mentions, sentiment and last scan.',
        'category' => 'SEO Engine',
        'accessLevel' => 'read',
        'inputSchema' => [ 'type' => 'object' ]
      ];

      $tools[] = [
        'name' => 'mwseo_ai_visibility_detail',
        'description' => 'Get the AI Visibility detail of one brand: each question tested, whether each AI provider mentioned the brand and at what rank, the competitors named with it, and the trend over past scans.',
        'category' => 'SEO Engine',
        'accessLevel' => 'read',
        'inputSchema' => [
          'type' => 'object',
          'properties' => [
            'brand_id' => [
              'type' => 'integer',
              'description' => 'The tracked brand ID, from mwseo_ai_visibility_brands.'
            ]
          ],
          'required' => [ 'brand_id' ]
        ]
      ];

      $tools[] = [
        'name' => 'mwseo_ai_visibility_suggest_questions',
        'description' => 'Propose the questions worth testing for a brand or product, about its category and never naming the brand. Nothing is created.',
        'category' => 'SEO Engine',
        'accessLevel' => 'read',
        'inputSchema' => [
          'type' => 'object',
          'properties' => [
            'name' => [
              'type' => 'string',
              'description' => 'The brand or product name, e.g. "Media Cleaner".'
            ],
            'description' => [
              'type' => 'string',
              'description' => 'What the product does, in one or two sentences. This matters: the name alone rarely says what people would actually ask an assistant for.'
            ],
            'competitors' => [
              'type' => 'array',
              'items' => [ 'type' => 'string' ],
              'description' => 'Known competing products, to steer the category framing.'
            ]
          ],
          'required' => [ 'name' ]
        ]
      ];

      $tools[] = [
        'name' => 'mwseo_ai_visibility_add_brand',
        'description' => 'Start tracking a brand or product in AI Visibility, with your questions or generated ones, and return its brand_id. It is not scanned: run mwseo_ai_visibility_scan next.',
        'category' => 'SEO Engine',
        'accessLevel' => 'write',
        'inputSchema' => [
          'type' => 'object',
          'properties' => [
            'name' => [
              'type' => 'string',
              'description' => 'The brand or product name, exactly as people would write it.'
            ],
            'url' => [
              'type' => 'string',
              'description' => 'The product page or site URL.'
            ],
            'description' => [
              'type' => 'string',
              'description' => 'What the product does, in one or two sentences. Used to generate the questions when none are given.'
            ],
            'competitors' => [
              'type' => 'array',
              'items' => [ 'type' => 'string' ],
              'description' => 'Known competing products to watch for in the answers.'
            ],
            'questions' => [
              'type' => 'array',
              'items' => [ 'type' => 'string' ],
              'description' => 'The questions to test, about the category rather than the brand. When omitted, a set is generated automatically.'
            ]
          ],
          'required' => [ 'name' ]
        ]
      ];

      $tools[] = [
        'name' => 'mwseo_ai_visibility_scan',
        'description' => 'Scan a tracked brand: ask every question to every configured AI provider and record whether the brand was recommended, at what rank and against whom. It costs money (one AI call per question per provider): the first call only reports the plan and the estimated cost, and nothing runs until you call again with confirm true. It runs in batches: pass back next_offset until remaining is 0.',
        'category' => 'SEO Engine',
        'accessLevel' => 'write',
        'inputSchema' => [
          'type' => 'object',
          'properties' => [
            'brand_id' => [
              'type' => 'integer',
              'description' => 'The tracked brand ID, from mwseo_ai_visibility_brands.'
            ],
            'confirm' => [
              'type' => 'boolean',
              'description' => 'Must be true to actually spend AI calls. Without it the tool only reports the plan and the estimated cost.',
              'default' => false
            ],
            'batch' => [
              'type' => 'string',
              'description' => 'Continue an in-progress scan: the batch returned by the previous call. Omit to start a new scan.'
            ],
            'offset' => [
              'type' => 'integer',
              'description' => 'Continue an in-progress scan: the next_offset returned by the previous call.',
              'default' => 0
            ],
            'max_units' => [
              'type' => 'integer',
              'description' => 'How many question-by-provider units to run in this call (1 to 20, default 6). Higher is faster but risks a request timeout.',
              'default' => 6
            ]
          ],
          'required' => [ 'brand_id' ]
        ]
      ];

      $tools[] = [
        'name' => 'mwseo_ai_visibility_delete_brand',
        'description' => 'Stop tracking a brand and delete it for good with its scan history. The first call shows what would be deleted; call again with confirm true.',
        'category' => 'SEO Engine',
        'accessLevel' => 'write',
        'inputSchema' => [
          'type' => 'object',
          'properties' => [
            'brand_id' => [
              'type' => 'integer',
              'description' => 'The tracked brand ID, from mwseo_ai_visibility_brands.'
            ],
            'confirm' => [
              'type' => 'boolean',
              'description' => 'Must be true to actually delete. Without it the tool only reports what would be removed.',
              'default' => false
            ]
          ],
          'required' => [ 'brand_id' ]
        ]
      ];
    }

    // Hints for the assistant's own safety prompts: which tools only read, and which can do
    // real damage. Derived here once, from each tool's access level, so a new tool gets them
    // without anyone having to remember.
    $destructive = [ 'mwseo_set_robots_txt', 'mwseo_ai_visibility_delete_brand', 'mwseo_delete_redirect' ];
    foreach ( $tools as &$tool ) {
      if ( strpos( $tool['name'] ?? '', 'mwseo_' ) !== 0 || isset( $tool['annotations'] ) ) {
        continue;
      }
      $tool['annotations'] = [
        'readOnlyHint' => ( $tool['accessLevel'] ?? '' ) === 'read',
        'destructiveHint' => in_array( $tool['name'], $destructive, true ),
      ];
    }
    unset( $tool );

    return $tools;
  }
  
  public function handle_tool_execution( $result, $tool, $args, $id ) {
    // Only handle our tools
    if ( strpos( $tool, 'mwseo_' ) !== 0 ) {
      return $result;
    }

    // Accept common aliases for the post id. These tools use "post_id", while
    // AI Engine's wp_* post tools use the WordPress-native "ID". Agents hopping
    // between suites guess the wrong spelling; mirror the variants so either
    // works. post_id is the only post identifier here, so this is safe.
    if ( is_array( $args ) ) {
      $idAliases = [ 'post_id', 'ID', 'id' ];
      $primaryId = null;
      foreach ( $idAliases as $k ) {
        if ( isset( $args[ $k ] ) && $args[ $k ] !== '' ) {
          $primaryId = $args[ $k ];
          break;
        }
      }
      if ( $primaryId !== null ) {
        foreach ( $idAliases as $k ) {
          if ( !isset( $args[ $k ] ) || $args[ $k ] === '' ) {
            $args[ $k ] = $primaryId;
          }
        }
      }
    }

    // Ensure API is initialized
    if ( !$this->api ) {
      return [ 'success' => false, 'error' => 'SEO Engine API not initialized' ];
    }
    
    try {
      $this->core->changes_module->set_author( 'agent' );
      switch ( $tool ) {
        // SEO Title Operations
        case 'mwseo_get_seo_title':
          return $this->api->get_seo_title( $args['post_id'] );
          
        case 'mwseo_set_seo_title':
          return $this->api->set_seo_title( $args['post_id'], $args['title'] );
          
        // SEO Excerpt Operations
        case 'mwseo_get_seo_excerpt':
          return $this->api->get_seo_excerpt( $args['post_id'] );
          
        case 'mwseo_set_seo_excerpt':
          return $this->api->set_seo_excerpt( $args['post_id'], $args['excerpt'] );
          
        case 'mwseo_set_seo_meta_bulk': {
          $items = isset( $args['items'] ) && is_array( $args['items'] ) ? array_values( $args['items'] ) : [];
          if ( empty( $items ) || count( $items ) > 100 ) {
            return [ 'success' => false, 'error' => 'Pass 1 to 100 items, each with a post_id and a title and/or an excerpt. Nothing was saved.' ];
          }
          $results = [];
          $failed = 0;
          foreach ( $items as $item ) {
            $item = is_array( $item ) ? $item : [];
            $post_id = (int) ( $item['post_id'] ?? $item['ID'] ?? $item['id'] ?? 0 );
            $result = [ 'post_id' => $post_id, 'saved' => [], 'errors' => [] ];
            foreach ( [ 'title' => 'set_seo_title', 'excerpt' => 'set_seo_excerpt' ] as $key => $method ) {
              if ( !isset( $item[ $key ] ) ) {
                continue;
              }
              $saved = is_string( $item[ $key ] ) ? $this->api->$method( $post_id, $item[ $key ] )
                : [ 'success' => false, 'message' => "The $key must be text." ];
              if ( $saved['success'] ) {
                $result['saved'][] = $key;
              }
              else {
                $result['errors'][] = $saved['message'];
              }
            }
            if ( !$result['saved'] && !$result['errors'] ) {
              $result['errors'][] = 'No title or excerpt was given.';
            }
            $failed += $result['errors'] ? 1 : 0;
            $results[] = array_filter( $result );
          }
          return [
            'success' => $failed < count( $items ),
            'data' => [ 'updated' => count( $items ) - $failed, 'failed' => $failed, 'results' => $results ]
          ];
        }

        // SEO Score Operations
        case 'mwseo_get_seo_score':
          $post = get_post( $args['post_id'] );
          if ( !$post ) {
            return [ 'success' => false, 'error' => 'Post not found' ];
          }

          // Get basic score info
          $score_data = $this->api->get_seo_score( $args['post_id'] );

          // Get full analysis data
          $analysis = get_post_meta( $post->ID, '_mwseo_analysis', true );

          if ( $analysis && isset( $analysis['tests'] ) ) {
            $score_data['analysis'] = $analysis;
          }

          return [ 'success' => true, 'data' => $score_data ];
          
        case 'mwseo_do_seo_scan':
          return $this->api->do_seo_scan( $args['post_id'] );
          
        case 'mwseo_get_scored_posts':
          // Note: get_scored_posts() returns a bare array, not a success wrapper
          $posts = $this->api->get_scored_posts();

          if ( !is_array( $posts ) ) {
            return [ 'success' => false, 'error' => 'Failed to retrieve scored posts' ];
          }

          // Apply filters if provided
          if ( isset( $args['post_type'] ) && !empty( $args['post_type'] ) ) {
            $posts = array_filter( $posts, function( $post ) use ( $args ) {
              $post_obj = get_post( $post['id'] );
              return $post_obj && $post_obj->post_type === $args['post_type'];
            });
          }

          if ( isset( $args['status'] ) && !empty( $args['status'] ) ) {
            $posts = array_filter( $posts, function( $post ) use ( $args ) {
              return isset( $post['status'] ) && $post['status'] === $args['status'];
            });
          }

          // Apply limit
          $limit = $args['limit'] ?? 100;
          $posts = array_slice( $posts, 0, $limit );

          return [ 'success' => true, 'data' => array_values( $posts ) ];
          
        // Insights
        case 'mwseo_get_insights':
          return $this->api->get_insights( $args['post_id'] );
          
        // Robots.txt Operations
        case 'mwseo_get_robots_txt':
          $content = $this->api->get_robots_txt();
          return [ 'success' => true, 'data' => [ 'content' => $content ] ];
          
        case 'mwseo_set_robots_txt':
          $result = $this->api->set_robots_txt( $args['content'] );
          return [ 'success' => true, 'data' => $result ];

        // Analytics Operations (Source-Agnostic)
        case 'mwseo_get_analytics_data':
          // metric is required - validate it exists
          if ( empty( $args['metric'] ) ) {
            return [ 'success' => false, 'error' => 'metric parameter is required. Must be "summary" or "top_posts".' ];
          }

          $metric = $args['metric'];
          $start_date = $args['start_date'] ?? null;
          $end_date = $args['end_date'] ?? null;
          $country = $args['country'] ?? null;
          $limit = $args['limit'] ?? 20;

          if ( $metric === 'summary' ) {
            // Use source-agnostic method (respects Display Source setting)
            $data = $this->core->get_analytics_summary( $start_date, $end_date );
            return [ 'success' => !empty( $data ), 'data' => $data ];
          }
          elseif ( $metric === 'top_posts' ) {
            // Use source-agnostic method (respects Display Source setting)
            $query_args = [
              'start_date' => $start_date,
              'end_date' => $end_date,
              'limit' => $limit
            ];

            $top_posts = $this->core->get_top_posts( $query_args );

            // Filter by country if specified (only works with Google Analytics data)
            if ( !empty( $country ) && $country !== 'all' && is_array( $top_posts ) ) {
              $top_posts = array_filter( $top_posts, function( $post ) use ( $country ) {
                return isset( $post['country'] ) && $post['country'] === $country;
              });
              $top_posts = array_values( $top_posts );
            }

            return [ 'success' => !empty( $top_posts ), 'data' => $top_posts ];
          }
          else {
            return [ 'success' => false, 'error' => 'Invalid metric. Must be "summary" or "top_posts".' ];
          }

        case 'mwseo_get_post_analytics':
          if ( empty( $args['post_id'] ) ) {
            return [ 'success' => false, 'error' => 'post_id parameter is required.' ];
          }

          $post_id = (int) $args['post_id'];
          $post = get_post( $post_id );
          if ( !$post ) {
            return [ 'success' => false, 'error' => 'Post not found with ID ' . $post_id . '.' ];
          }

          $permalink = get_permalink( $post_id );
          $page_path = wp_parse_url( $permalink, PHP_URL_PATH ) ?: '/';
          $start_date = $args['start_date'] ?? null;
          $end_date = $args['end_date'] ?? null;

          $data = $this->core->get_post_analytics( $post_id, $page_path, $start_date, $end_date );

          if ( empty( $data ) ) {
            return [
              'success' => true,
              'data' => [
                'post_id' => $post_id,
                'post_title' => $post->post_title,
                'post_url' => $permalink,
                'message' => 'No analytics data found for this post in the selected date range.'
              ]
            ];
          }

          $data['post_id'] = $post_id;
          $data['post_title'] = $post->post_title;
          $data['post_url'] = $permalink;

          return [ 'success' => true, 'data' => $data ];

        case 'mwseo_get_chatbot_visits':
          $days = min( 365, max( 1, (int) ( $args['days'] ?? 28 ) ) );
          $chatbots = new Meow_MWSEO_Modules_Chatbots( $this->core );
          $data = $chatbots->get_summary( wp_date( 'Y-m-d', strtotime( '-' . ( $days - 1 ) . ' days' ) ), wp_date( 'Y-m-d' ), min( 100, max( 1, (int) ( $args['limit'] ?? 20 ) ) ) );
          return $data ? [ 'success' => true, 'data' => $data ] : [ 'success' => false, 'error' => 'The visitor counter of this site is off, not connected, or cannot tell where visitors come from.' ];

        case 'mwseo_get_analytics_top_countries':
          // Use source-agnostic method (respects Display Source setting)
          $top_posts = $this->core->get_top_posts( [] );

          if ( empty( $top_posts ) || !is_array( $top_posts ) ) {
            return [ 'success' => false, 'data' => [] ];
          }

          // Aggregate visitor counts by country (if country data is available)
          $country_stats = [];
          foreach ( $top_posts as $post ) {
            if ( isset( $post['country'] ) ) {
              $country = $post['country'];
              // Use unique_visitors if available, fallback to visits, then to 1
              $visitors = isset( $post['unique_visitors'] ) ? (int) $post['unique_visitors'] :
                         (isset( $post['visits'] ) ? (int) $post['visits'] : 1);

              if ( !isset( $country_stats[$country] ) ) {
                $country_stats[$country] = [
                  'country' => $country,
                  'visitors' => 0
                ];
              }
              $country_stats[$country]['visitors'] += $visitors;
            }
          }

          // If no country data found (e.g., Private Analytics), return error
          if ( empty( $country_stats ) ) {
            return [
              'success' => false,
              'error' => 'Country data not available with current analytics source. This feature requires Google Analytics or Plausible Analytics.',
              'data' => []
            ];
          }

          // Sort by visitor count descending
          usort( $country_stats, function( $a, $b ) {
            return $b['visitors'] - $a['visitors'];
          });

          return [ 'success' => true, 'data' => array_values( $country_stats ) ];
          
        // Utility Tools
        case 'mwseo_get_post_by_slug':
          $post = get_page_by_path( 
            $args['slug'], 
            OBJECT, 
            $args['post_type'] ?? 'post' 
          );
          if ( $post ) {
            return [ 
              'success' => true, 
              'data' => [ 
                'post_id' => $post->ID,
                'post_title' => $post->post_title,
                'post_type' => $post->post_type
              ] 
            ];
          }
          return [ 'success' => false, 'error' => 'Post not found' ];
          
        case 'mwseo_bulk_seo_scan': {
          // Bulk runs QUICK scans: sub-second each, they refresh the failing-test counts after
          // content fixes (the actual bulk use case) and preserve existing AI results. Full AI
          // analysis takes seconds per post and times out in bulk, so it stays per-post via
          // mwseo_do_seo_scan. The batch is capped and the rest handed back explicitly instead
          // of timing out halfway with no explanation. On big sites one scan can take seconds
          // (it looks for links to the post in all the others), hence the time budget too.
          $requested = array_values( array_unique( array_map( 'intval', (array) $args['post_ids'] ) ) );
          $results = [];
          $start = microtime( true );
          foreach ( array_slice( $requested, 0, 20 ) as $post_id ) {
            if ( microtime( true ) - $start > 20 ) {
              break;
            }
            $post = get_post( $post_id );
            $results[$post_id] = $post
              ? $this->core->calculate_seo_score( $post, 'quick' )
              : [ 'success' => false, 'message' => 'Post not found.' ];
          }
          $skipped = array_slice( $requested, count( $results ) );
          $response = [ 'success' => true, 'mode' => 'quick', 'data' => $results ];
          if ( !empty( $skipped ) ) {
            $response['skipped'] = $skipped;
            $response['note'] = 'A call scans up to 20 posts or 20 seconds, to stay within HTTP timeouts. Call again with the skipped IDs. For a full AI re-analysis of one post, use mwseo_do_seo_scan.';
          }
          return $response;
        }
          
        // Advanced SEO Tools
        case 'mwseo_get_posts_by_score_range':
          // Note: get_scored_posts() returns a bare array, not a success wrapper
          $posts = $this->api->get_scored_posts();

          if ( !is_array( $posts ) ) {
            return [ 'success' => false, 'error' => 'Failed to retrieve scored posts' ];
          }

          $filtered = array_filter( $posts, function( $post ) use ( $args ) {
            $score = $post['score'] ?? 0;
            return $score >= $args['min_score'] && $score <= $args['max_score'];
          });

          return [ 'success' => true, 'data' => array_values( $filtered ) ];
          
        case 'mwseo_get_posts_missing_seo':
          // TODO: meta_key_seo_title and meta_key_seo_excerpt should migrate to _mwseo_title and _mwseo_excerpt
          $query_args = [
            'post_type' => !empty($args['post_type']) ? $args['post_type'] : ['post', 'page'],
            'posts_per_page' => $args['limit'] ?? 50,
            'meta_query' => [
              'relation' => 'OR',
              [
                'key' => $this->core->meta_key_seo_title,
                'compare' => 'NOT EXISTS'
              ],
              [
                'key' => $this->core->meta_key_seo_excerpt,
                'compare' => 'NOT EXISTS'
              ]
            ]
          ];
          
          $posts = get_posts( $query_args );
          $results = [];
          
          foreach ( $posts as $post ) {
            $results[] = [
              'post_id' => $post->ID,
              'post_title' => $post->post_title,
              'post_type' => $post->post_type,
              'permalink' => get_permalink( $post->ID ),
              'missing_title' => !get_post_meta( $post->ID, $this->core->meta_key_seo_title, true ),
              'missing_excerpt' => !get_post_meta( $post->ID, $this->core->meta_key_seo_excerpt, true )
            ];
          }
          
          return [ 'success' => true, 'data' => $results ];

        case 'mwseo_get_posts_needing_seo':
          // Find posts where the EFFECTIVE SEO (custom or auto-generated) has actual problems
          $post_type = !empty( $args['post_type'] ) ? $args['post_type'] : ['post', 'page'];
          $issue_type = $args['issue_type'] ?? 'any';
          $limit = $args['limit'] ?? 50;

          $results = [];
          // Every post has to be evaluated to know whether it has an issue, so this walks
          // the whole site in chunks and stops as soon as $limit matches are collected.
          foreach ( $this->each_post( [ 'post_type' => $post_type, 'post_status' => 'publish' ] ) as $post ) {
            $seo_eval = $this->evaluate_effective_seo( $post );

            // Filter by issue type
            $has_relevant_issue = false;
            if ( $issue_type === 'title' && !empty( $seo_eval['title_issues'] ) ) {
              $has_relevant_issue = true;
            } elseif ( $issue_type === 'description' && !empty( $seo_eval['description_issues'] ) ) {
              $has_relevant_issue = true;
            } elseif ( $issue_type === 'any' && $seo_eval['needs_attention'] ) {
              $has_relevant_issue = true;
            }

            if ( $has_relevant_issue ) {
              $results[] = [
                'post_id' => $post->ID,
                'post_title' => $post->post_title,
                'post_type' => $post->post_type,
                'permalink' => get_permalink( $post->ID ),
                'effective_title' => $seo_eval['effective_title'],
                'effective_description' => $seo_eval['effective_description'],
                'title_display_width' => $seo_eval['title_display_width'],
                'description_display_width' => $seo_eval['description_display_width'],
                'title_issues' => $seo_eval['title_issues'],
                'description_issues' => $seo_eval['description_issues'],
                'has_custom_title' => $seo_eval['has_custom_title'],
                'has_custom_description' => $seo_eval['has_custom_description']
              ];

              if ( count( $results ) >= $limit ) {
                break;
              }
            }
          }

          return [ 'success' => true, 'data' => $results ];

        case 'mwseo_search_posts':
          // Empty search_term silently returned recent posts via get_posts('s'=>'').
          // Validate input and run a direct LIKE query for predictable matching.
          // \p{Z} covers the full-width space typed between Japanese words.
          $words = preg_split( '/[\s\p{Z}]+/u', (string) ( $args['search_term'] ?? '' ), -1, PREG_SPLIT_NO_EMPTY );
          if ( empty( $words ) ) {
            return [ 'success' => false, 'error' => 'search_term is required and cannot be empty' ];
          }

          $limit = isset( $args['limit'] ) ? max( 1, min( 100, (int) $args['limit'] ) ) : 20;
          $post_types = !empty( $args['post_type'] ) ? (array) $args['post_type']
            : array_values( array_diff( get_post_types( [ 'public' => true ] ), [ 'attachment' ] ) );

          global $wpdb;
          $likes = array_map( function ( $word ) use ( $wpdb ) { return '%' . $wpdb->esc_like( $word ) . '%'; }, $words );
          $in_title = implode( ' AND ', array_fill( 0, count( $words ), 'post_title LIKE %s' ) );
          $anywhere = implode( ' AND ', array_fill( 0, count( $words ), '( post_title LIKE %s OR post_content LIKE %s OR post_excerpt LIKE %s )' ) );
          $type_placeholders = implode( ',', array_fill( 0, count( $post_types ), '%s' ) );

          $sql = "SELECT ID FROM {$wpdb->posts}
            WHERE post_status = 'publish'
              AND post_type IN ($type_placeholders)
              AND $anywhere
            ORDER BY
              CASE WHEN $in_title THEN 0 ELSE 1 END,
              post_date DESC
            LIMIT %d";

          $params = $post_types;
          foreach ( $likes as $like ) {
            array_push( $params, $like, $like, $like );
          }
          $params = array_merge( $params, $likes, [ $limit ] );
          $post_ids = $wpdb->get_col( $wpdb->prepare( $sql, $params ) );

          $results = [];
          foreach ( $post_ids as $post_id ) {
            $post = get_post( $post_id );
            if ( !$post ) continue;
            $results[] = [
              'post_id' => $post->ID,
              'post_title' => $post->post_title,
              'post_type' => $post->post_type,
              'permalink' => get_permalink( $post->ID ),
              'seo_score' => get_post_meta( $post->ID, '_mwseo_score', true ) ?: null
            ];
          }

          return [ 'success' => true, 'data' => $results ];
          
        case 'mwseo_get_recent_posts':
          $date_query = [
            [
              'after' => $args['days'] . ' days ago',
              'inclusive' => true
            ]
          ];
          
          $query_args = [
            'post_type' => $args['post_type'] ?? 'post',
            'date_query' => $date_query,
            'orderby' => 'date',
            'order' => 'DESC'
          ];

          $results = [];

          foreach ( $this->each_post( $query_args ) as $post ) {
            $results[] = [
              'post_id' => $post->ID,
              'post_title' => $post->post_title,
              'post_date' => $post->post_date,
              'permalink' => get_permalink( $post->ID ),
              'seo_score' => get_post_meta( $post->ID, '_mwseo_score', true ) ?: null,
              'has_seo_title' => (bool) get_post_meta( $post->ID, $this->core->meta_key_seo_title, true ),
              'has_seo_excerpt' => (bool) get_post_meta( $post->ID, $this->core->meta_key_seo_excerpt, true )
            ];
          }
          
          return [ 'success' => true, 'data' => $results ];
          
        case 'mwseo_generate_sitemap_preview':
          $query_args = [
            'post_type' => !empty($args['post_type']) ? $args['post_type'] : ['post', 'page'],
            'posts_per_page' => $args['limit'] ?? 100,
            'post_status' => 'publish',
            'orderby' => 'modified',
            'order' => 'DESC'
          ];
          
          $posts = get_posts( $query_args );
          $urls = [];
          
          foreach ( $posts as $post ) {
            $urls[] = [
              'loc' => get_permalink( $post->ID ),
              'lastmod' => get_post_modified_time( 'c', false, $post ),
              'post_title' => $post->post_title,
              'post_type' => $post->post_type
            ];
          }
          
          return [ 'success' => true, 'data' => $urls ];
          
        case 'mwseo_check_duplicate_titles':
          // Compare the title that is actually rendered: the custom SEO title, else the post
          // title (the " | Site Name" suffix is the same for every post, so it's left out).
          $groups = [];
          $post_types = array_diff( $this->core->get_post_types(), [ 'attachment' ] );
          foreach ( $this->each_post( [ 'post_type' => $post_types, 'post_status' => 'publish' ] ) as $post ) {
            $seo_title = get_post_meta( $post->ID, $this->core->meta_key_seo_title, true );
            $source = empty( $seo_title ) ? 'post_title' : 'seo_title';
            $title = $source === 'seo_title' ? $seo_title : get_the_title( $post );
            $title = trim( html_entity_decode( wp_strip_all_tags( $title ), ENT_QUOTES, 'UTF-8' ) );
            $key = $this->normalize_title( $title );
            if ( $key === '' ) {
              continue;
            }
            $groups[$key][] = [
              'post_id' => $post->ID,
              'post_type' => $post->post_type,
              'title' => $title,
              'source' => $source
            ];
          }

          $duplicates = [];
          foreach ( $groups as $posts ) {
            if ( count( $posts ) < 2 ) {
              continue;
            }
            $titles = array_unique( array_column( $posts, 'title' ) );
            foreach ( $posts as &$entry ) {
              $entry['permalink'] = get_permalink( $entry['post_id'] );
            }
            unset( $entry );
            $duplicates[] = [
              'title' => $posts[0]['title'],
              'match' => count( $titles ) === 1 ? 'exact' : 'similar',
              'count' => count( $posts ),
              'posts' => $posts
            ];
          }
          usort( $duplicates, function ( $a, $b ) {
            return $b['count'] - $a['count'];
          } );

          return [ 'success' => true, 'data' => $duplicates ];

        case 'mwseo_get_seo_statistics':
          $stats = [
            'total_posts' => 0,
            // Custom SEO counts (for backward compatibility)
            'posts_with_seo_title' => 0,
            'posts_with_seo_excerpt' => 0,
            // Scoring stats
            'posts_with_score' => 0,
            'average_score' => 0,
            'score_distribution' => [
              'A' => 0,
              'B' => 0,
              'C' => 0,
              'D' => 0,
              'F' => 0
            ],
            // NEW: Actual issue counts (these are what matter for prioritization)
            'posts_with_title_issues' => 0,
            'posts_with_description_issues' => 0,
            'posts_needing_attention' => 0
          ];

          $total_score = 0;
          $scored_posts = 0;

          foreach ( $this->each_post( [ 'post_type' => ['post', 'page'], 'post_status' => 'publish' ] ) as $post ) {
            $stats['total_posts']++;

            $seo_eval = $this->evaluate_effective_seo( $post );
            if ( $seo_eval['has_custom_title'] ) {
              $stats['posts_with_seo_title']++;
            }
            if ( $seo_eval['has_custom_description'] ) {
              $stats['posts_with_seo_excerpt']++;
            }
            if ( !empty( $seo_eval['title_issues'] ) ) {
              $stats['posts_with_title_issues']++;
            }
            if ( !empty( $seo_eval['description_issues'] ) ) {
              $stats['posts_with_description_issues']++;
            }
            if ( $seo_eval['needs_attention'] ) {
              $stats['posts_needing_attention']++;
            }

            $score = get_post_meta( $post->ID, '_mwseo_score', true );
            if ( $score ) {
              $stats['posts_with_score']++;
              $total_score += (int) $score;
              $scored_posts++;

              // Determine grade
              if ( $score >= 90 ) $stats['score_distribution']['A']++;
              elseif ( $score >= 80 ) $stats['score_distribution']['B']++;
              elseif ( $score >= 70 ) $stats['score_distribution']['C']++;
              elseif ( $score >= 60 ) $stats['score_distribution']['D']++;
              else $stats['score_distribution']['F']++;
            }
          }

          if ( $scored_posts > 0 ) {
            $stats['average_score'] = round( $total_score / $scored_posts, 1 );
          }

          // Rates (renamed from "coverage" for clarity - low rate is fine if auto-generated SEO is good)
          $stats['custom_title_rate'] = $stats['total_posts'] > 0 ? round( ( $stats['posts_with_seo_title'] / $stats['total_posts'] ) * 100, 1 ) : 0;
          $stats['custom_excerpt_rate'] = $stats['total_posts'] > 0 ? round( ( $stats['posts_with_seo_excerpt'] / $stats['total_posts'] ) * 100, 1 ) : 0;
          // Keep old names for backward compatibility
          $stats['seo_title_coverage'] = $stats['custom_title_rate'];
          $stats['seo_excerpt_coverage'] = $stats['custom_excerpt_rate'];

          return [ 'success' => true, 'data' => $stats ];

        // AI Keywords
        case 'mwseo_get_ai_keywords':
          $post = get_post( $args['post_id'] );
          if ( !$post ) {
            return [ 'success' => false, 'error' => 'Post not found' ];
          }

          $keywords = get_post_meta( $post->ID, '_mwseo_keywords', true );
          return [
            'success' => true,
            'data' => [
              'post_id' => $post->ID,
              'keywords' => $keywords ?: []
            ]
          ];

        case 'mwseo_set_ai_keywords':
          $post = get_post( $args['post_id'] );
          if ( !$post ) {
            return [ 'success' => false, 'error' => 'Post not found' ];
          }

          $keywords = $args['keywords'];
          if ( !is_array( $keywords ) ) {
            return [ 'success' => false, 'error' => 'Keywords must be an array' ];
          }

          // Limit to 10 keywords max
          $keywords = array_slice( $keywords, 0, 10 );

          update_post_meta( $post->ID, '_mwseo_keywords', $keywords );
          return [
            'success' => true,
            'data' => [
              'post_id' => $post->ID,
              'keywords' => $keywords
            ],
            'message' => 'AI keywords updated successfully'
          ];

        // Bot Analytics - Advanced Tools
        case 'mwseo_query_bot_traffic':
          $query_args = array(
            'start_date' => $args['start_date'] ?? null,
            'end_date' => $args['end_date'] ?? null,
            'post_id' => $args['post_id'] ?? null,
            'bot_name' => $args['bot_name'] ?? null,
            'bot_type' => $args['bot_type'] ?? null,
            'group_by' => $args['group_by'] ?? null,
            'metric' => $args['metric'] ?? 'visits'
          );

          $result = $this->core->query_bot_traffic( $query_args );
          return [ 'success' => true, 'data' => $result ];

        case 'mwseo_rank_posts_for_bots':
          $rank_args = array(
            'order' => $args['order'] ?? 'most',
            'limit' => $args['limit'] ?? 20,
            'min_visits' => $args['min_visits'] ?? 0,
            'bot_name' => $args['bot_name'] ?? null,
            'post_type' => $args['post_type'] ?? null,
            'days' => $args['days'] ?? 30
          );

          $result = $this->core->rank_posts_for_bots( $rank_args );
          return [ 'success' => true, 'data' => $result ];

        case 'mwseo_bot_profile':
          if ( empty( $args['bot_name'] ) ) {
            return [ 'success' => false, 'error' => 'bot_name is required' ];
          }

          $result = $this->core->get_bot_profile(
            $args['bot_name'],
            $args['start_date'] ?? null,
            $args['end_date'] ?? null
          );

          return [ 'success' => true, 'data' => $result ];

        case 'mwseo_compare_bot_periods':
          $compare_args = array(
            'period1_start' => $args['period1_start'] ?? null,
            'period1_end' => $args['period1_end'] ?? null,
            'period2_start' => $args['period2_start'] ?? null,
            'period2_end' => $args['period2_end'] ?? null,
            'bot_name' => $args['bot_name'] ?? null,
            'post_id' => $args['post_id'] ?? null
          );

          $result = $this->core->compare_bot_periods( $compare_args );
          return [ 'success' => true, 'data' => $result ];

        case 'mwseo_bot_mix':
          $mix_args = array(
            'start_date' => $args['start_date'] ?? null,
            'end_date' => $args['end_date'] ?? null,
            'post_type' => $args['post_type'] ?? null
          );

          $result = $this->core->get_bot_mix( $mix_args );
          return [ 'success' => true, 'data' => $result ];

        // Magic Fix / Issues
        case 'mwseo_get_issues':
          // Per-post mode
          if ( !empty( $args['post_id'] ) ) {
            $post = get_post( $args['post_id'] );
            if ( !$post ) {
              return [ 'success' => false, 'error' => 'Post not found' ];
            }

            $analysis = get_post_meta( $post->ID, '_mwseo_analysis', true );
            $codes = get_post_meta( $post->ID, '_mwseo_codes', true );

            if ( !$analysis || !isset( $analysis['tests'] ) ) {
              return [
                'success' => false,
                'error' => 'No analysis found for this post. Run mwseo_do_seo_scan first.'
              ];
            }

            $issues = [];
            foreach ( $analysis['tests'] as $test_name => $score ) {
              if ( $score === 'NA' ) continue;
              if ( $score < 70 ) {
                $issues[] = [
                  'test' => $test_name,
                  'score' => $score,
                  'severity' => $score < 40 ? 'high' : 'medium'
                ];
              }
            }

            return [
              'success' => true,
              'data' => [
                'post_id' => $post->ID,
                'overall_score' => $analysis['overall'] ?? 0,
                'last_analyzed' => !empty( $analysis['timestamp'] ) ? gmdate( 'c', $analysis['timestamp'] ) : null,
                'issues' => $issues,
                'codes' => $codes ?: []
              ]
            ];
          }

          // Site-wide aggregate mode — delegate to the shared aggregator so the
          // MCP tool and the /aggregate_issues REST endpoint never drift apart.
          global $mwseo_score;
          if ( !$mwseo_score ) {
            return [ 'success' => false, 'error' => 'Score module not initialized.' ];
          }

          $data = $mwseo_score->aggregate_issues( [
            'sample_size' => isset( $args['sample_size'] ) ? (int) $args['sample_size'] : 5000,
            'post_type'   => !empty( $args['post_type'] ) ? (array) $args['post_type'] : null,
          ] );

          // Dates an assistant can read, rather than timestamps.
          $date = function ( $time ) { return $time ? gmdate( 'c', $time ) : null; };
          $data['last_analyzed'] = $date( $data['last_analyzed'] );
          $data['oldest_analyzed'] = $date( $data['oldest_analyzed'] );
          foreach ( $data['top_failing_tests'] as &$test ) {
            $test['oldest_analyzed'] = $date( $test['oldest_analyzed'] );
          }
          unset( $test );
          if ( $data['posts_changed_since_scan'] > 0 ) {
            $data['note'] = $data['posts_changed_since_scan'] . ' posts were modified after their last scan, so these counts may be outdated. Refresh posts with mwseo_bulk_seo_scan.';
          }

          return [ 'success' => true, 'data' => $data ];

        case 'mwseo_get_orphan_pages':
          $post_type = !empty( $args['post_type'] ) ? (array) $args['post_type'] : [ 'post' ];
          $lang = isset( $args['lang'] ) ? (string) $args['lang'] : '';
          $created_after = isset( $args['created_after'] ) ? (string) $args['created_after'] : '';
          $min_word_count = isset( $args['min_word_count'] ) ? max( 0, (int) $args['min_word_count'] ) : 300;
          $limit = isset( $args['limit'] ) ? max( 1, min( 500, (int) $args['limit'] ) ) : 50;
          $scan_limit = 2000;

          $query_args = [
            'post_type' => $post_type,
            'post_status' => 'publish',
            'posts_per_page' => $scan_limit,
            'orderby' => 'date',
            'order' => 'DESC',
          ];
          if ( $created_after !== '' ) {
            $query_args['date_query'] = [ [ 'after' => $created_after, 'inclusive' => true ] ];
          }
          $query_args = $this->core->apply_language_filter( $query_args, $lang );

          $candidates = get_posts( $query_args );
          $orphans = [];
          $scanned = 0;
          $page_list_ids = $this->core->get_navigation_linked_ids();

          global $wpdb;
          foreach ( $candidates as $candidate ) {
            $scanned++;

            $stripped = strip_tags( $candidate->post_content );
            $word_count = $this->core->count_words( $stripped );
            if ( $word_count === 0 && mb_strlen( $stripped ) > 0 ) {
              // CJK / non-Latin fallback: rough proxy via character count.
              $word_count = (int) ( mb_strlen( $stripped ) / 2 );
            }
            if ( $word_count < $min_word_count ) continue;

            // Approximate inbound count via slug substring match. Over-counts
            // mentions vs. real links, which means we may miss some orphans
            // (false negatives) — the safer error direction than false positives.
            if ( empty( $candidate->post_name ) ) continue;
            if ( in_array( (int) $candidate->ID, $page_list_ids, true ) ) continue;
            $like_slug = '%' . $wpdb->esc_like( '/' . $candidate->post_name . '/' ) . '%';
            $inbound = (int) $wpdb->get_var( $wpdb->prepare(
              "SELECT COUNT(*) FROM {$wpdb->posts}
                WHERE post_status = 'publish' AND ID != %d AND post_content LIKE %s",
              $candidate->ID, $like_slug
            ) );

            if ( $inbound > 0 ) continue;

            $orphans[] = [
              'post_id' => $candidate->ID,
              'post_title' => $candidate->post_title,
              'permalink' => get_permalink( $candidate ),
              'post_type' => $candidate->post_type,
              'post_date' => $candidate->post_date,
              'word_count' => $word_count,
            ];
          }

          usort( $orphans, function( $a, $b ) { return $b['word_count'] - $a['word_count']; } );
          $orphans = array_slice( $orphans, 0, $limit );

          return [
            'success' => true,
            'data' => [
              'scanned' => $scanned,
              'scan_limit' => $scan_limit,
              'truncated' => $scanned >= $scan_limit,
              'orphans' => $orphans,
            ]
          ];

        case 'mwseo_suggest_internal_links':
          if ( !$this->core->pro || !$this->core->pro->magic_fix ) {
            return [ 'success' => false, 'error' => 'Magic Fix is not available (Pro required).' ];
          }

          // Resolve to a post-like object: either a real WP_Post or a pseudo-post for drafts.
          $is_draft = false;
          if ( !empty( $args['post_id'] ) ) {
            $post = get_post( $args['post_id'] );
            if ( !$post ) {
              return [ 'success' => false, 'error' => 'Post not found' ];
            }
          } else if ( !empty( $args['draft_content'] ) && is_array( $args['draft_content'] ) ) {
            $draft = $args['draft_content'];
            if ( empty( $draft['title'] ) || empty( $draft['content'] ) ) {
              return [ 'success' => false, 'error' => 'draft_content requires both title and content.' ];
            }
            // Pseudo-post: ID=0 makes step2 skip category/tag lookups and fall through to
            // pure keyword search, which is the right behavior for an unpublished draft.
            $post = new stdClass();
            $post->ID = 0;
            $post->post_title = (string) $draft['title'];
            $post->post_content = (string) $draft['content'];
            $post->post_excerpt = '';
            $post->post_type = !empty( $draft['post_type'] ) ? (string) $draft['post_type'] : 'post';
            $is_draft = true;
          } else {
            return [ 'success' => false, 'error' => 'Either post_id or draft_content is required.' ];
          }

          $max_candidates = isset( $args['max_candidates'] ) ? max( 1, min( 10, (int) $args['max_candidates'] ) ) : 10;
          $magic = $this->core->pro->magic_fix;

          // Steps 1-3 only. Step 4 (placement generation) is sequential AI calls
          // that easily blow past MCP timeouts; call mwseo_generate_internal_link_placements
          // per chosen target instead.
          $keywords = $magic->internal_links_step1( $post );
          $candidates = $magic->internal_links_step2( $post, $keywords );
          $selected_ids = $magic->internal_links_step3( $post, $candidates );

          $suggestions = [];
          $processed = 0;
          foreach ( $selected_ids as $target_id ) {
            if ( $processed >= $max_candidates ) break;

            $target_post = get_post( (int) $target_id );
            if ( !$target_post ) continue;

            $context = $magic->extract_candidate_context( $target_post, $keywords );

            $suggestions[] = [
              'post_id' => $target_post->ID,
              'post_title' => $target_post->post_title,
              'post_url' => get_permalink( $target_post ),
              'context_excerpt' => $context,
            ];
            $processed++;
          }

          return [
            'success' => true,
            'data' => [
              'mode' => $is_draft ? 'draft' : 'post',
              'keywords' => $keywords,
              'candidates_considered' => count( $candidates ),
              'suggestions' => $suggestions,
              'next_step' => 'For each promising candidate, call mwseo_generate_internal_link_placements with target_post_id=<candidate post_id> to get placement suggestions.'
            ]
          ];

        case 'mwseo_suggest_seo_title': {
          if ( empty( $args['post_id'] ) ) {
            return [ 'success' => false, 'error' => 'post_id is required.' ];
          }
          $post = get_post( (int) $args['post_id'] );
          if ( !$post ) {
            return [ 'success' => false, 'error' => 'Post not found.' ];
          }
          global $mwai;
          if ( !$mwai ) {
            return [ 'success' => false, 'error' => 'AI Engine is not available.' ];
          }

          $count = isset( $args['count'] ) ? max( 1, min( 10, (int) $args['count'] ) ) : 3;
          $target_query = !empty( $args['target_query'] ) ? trim( (string) $args['target_query'] ) : '';
          $current_title = get_post_meta( $post->ID, $this->core->meta_key_seo_title, true ) ?: $post->post_title;
          $language = $this->core->get_post_language_name( $post->ID );
          $excerpt = wp_trim_words( strip_tags( $post->post_content ), 60 );

          $query_line = $target_query !== ''
            ? sprintf( 'The page should rank for: "%s". Include this phrasing naturally where it fits.', $target_query )
            : '';

          $prompt = sprintf(
            "Write %d distinct SEO title candidates for the post below. Titles must:\n" .
            "- Be 30 to 70 characters\n" .
            "- Be specific (no clickbait, no all-caps). " . Meow_MWSEO_Modules_Suggestions::TITLE_RULE . "\n" .
            "- Avoid emoji and trailing punctuation\n" .
            "%s\n" .
            "\nCurrent title: %s\nPost content sample: %s\n\nReturn ONLY a JSON array of strings, nothing else.",
            $count, $query_line, $current_title, $excerpt
          );
          $prompt = sprintf( '<instructions>Reply ONLY with a JSON array of %d title strings in %s. No other text, no markdown fences. %s</instructions> <prompt>%s</prompt>', $count, $language, Meow_MWSEO_Modules_Suggestions::STYLE_RULE, $prompt );

          $raw = $mwai->simpleTextQuery( $prompt, $this->core->ai_params() );
          $raw = trim( (string) $raw );
          $raw = preg_replace( '/^```(json)?\s*/m', '', $raw );
          $raw = preg_replace( '/```\s*$/m', '', $raw );
          $candidates = json_decode( trim( $raw ), true );
          if ( !is_array( $candidates ) ) {
            return [ 'success' => false, 'error' => 'AI returned an unparseable response.', '_raw' => substr( $raw, 0, 200 ) ];
          }
          $candidates = array_values( array_filter( array_map( 'trim', array_map( 'strval', $candidates ) ) ) );
          $candidates = array_slice( $candidates, 0, $count );

          return [
            'success' => true,
            'data' => [
              'post_id' => $post->ID,
              'current_title' => $current_title,
              'candidates' => $candidates,
              'next_step' => sprintf( 'Pick a candidate and apply it with mwseo_set_seo_title post_id=%d title="<chosen>".', $post->ID )
            ]
          ];
        }

        case 'mwseo_suggest_seo_excerpt': {
          if ( empty( $args['post_id'] ) ) {
            return [ 'success' => false, 'error' => 'post_id is required.' ];
          }
          $post = get_post( (int) $args['post_id'] );
          if ( !$post ) {
            return [ 'success' => false, 'error' => 'Post not found.' ];
          }
          global $mwai;
          if ( !$mwai ) {
            return [ 'success' => false, 'error' => 'AI Engine is not available.' ];
          }

          $count = isset( $args['count'] ) ? max( 1, min( 10, (int) $args['count'] ) ) : 3;
          $target_query = !empty( $args['target_query'] ) ? trim( (string) $args['target_query'] ) : '';
          $current_excerpt = get_post_meta( $post->ID, $this->core->meta_key_seo_excerpt, true ) ?: $post->post_excerpt;
          $language = $this->core->get_post_language_name( $post->ID );
          $content_sample = wp_trim_words( strip_tags( $post->post_content ), 120 );

          $query_line = $target_query !== ''
            ? sprintf( 'The page should rank for: "%s". Include this phrasing naturally where it fits.', $target_query )
            : '';

          $prompt = sprintf(
            "Write %d distinct meta description candidates for the post below. Each must:\n" .
            "- Be 120 to 155 characters\n" .
            "- Summarize the page's actual value and invite the click (no clickbait, no all-caps)\n" .
            "- Avoid emoji and quotation marks\n" .
            "%s\n" .
            "\nPost title: %s\nCurrent meta description: %s\nPost content sample: %s\n\nReturn ONLY a JSON array of strings, nothing else.",
            $count, $query_line, $post->post_title, ( $current_excerpt ?: '(none)' ), $content_sample
          );
          $prompt = sprintf( '<instructions>Reply ONLY with a JSON array of %d meta description strings in %s. No other text, no markdown fences. %s</instructions> <prompt>%s</prompt>', $count, $language, Meow_MWSEO_Modules_Suggestions::STYLE_RULE, $prompt );

          $raw = $mwai->simpleTextQuery( $prompt, $this->core->ai_params() );
          $raw = trim( (string) $raw );
          $raw = preg_replace( '/^```(json)?\s*/m', '', $raw );
          $raw = preg_replace( '/```\s*$/m', '', $raw );
          $candidates = json_decode( trim( $raw ), true );
          if ( !is_array( $candidates ) ) {
            return [ 'success' => false, 'error' => 'AI returned an unparseable response.', '_raw' => substr( $raw, 0, 200 ) ];
          }
          $candidates = array_values( array_filter( array_map( 'trim', array_map( 'strval', $candidates ) ) ) );
          $candidates = array_slice( $candidates, 0, $count );

          return [
            'success' => true,
            'data' => [
              'post_id' => $post->ID,
              'current_excerpt' => $current_excerpt,
              'candidates' => $candidates,
              'next_step' => sprintf( 'Pick a candidate and apply it with mwseo_set_seo_excerpt post_id=%d excerpt="<chosen>".', $post->ID )
            ]
          ];
        }

        case 'mwseo_generate_internal_link_placements':
          if ( !$this->core->pro || !$this->core->pro->magic_fix ) {
            return [ 'success' => false, 'error' => 'Magic Fix is not available (Pro required).' ];
          }
          if ( empty( $args['target_post_id'] ) ) {
            return [ 'success' => false, 'error' => 'target_post_id is required.' ];
          }
          $target_post = get_post( (int) $args['target_post_id'] );
          if ( !$target_post ) {
            return [ 'success' => false, 'error' => 'Target post not found.' ];
          }

          // Resolve source: real post or draft pseudo-post
          if ( !empty( $args['post_id'] ) ) {
            $source = get_post( $args['post_id'] );
            if ( !$source ) {
              return [ 'success' => false, 'error' => 'Source post not found.' ];
            }
          } else if ( !empty( $args['draft_content'] ) && is_array( $args['draft_content'] ) ) {
            $draft = $args['draft_content'];
            if ( empty( $draft['title'] ) || empty( $draft['content'] ) ) {
              return [ 'success' => false, 'error' => 'draft_content requires both title and content.' ];
            }
            $source = new stdClass();
            $source->ID = 0;
            $source->post_title = (string) $draft['title'];
            $source->post_content = (string) $draft['content'];
            $source->post_excerpt = '';
            $source->post_type = !empty( $draft['post_type'] ) ? (string) $draft['post_type'] : 'post';
          } else {
            return [ 'success' => false, 'error' => 'Either post_id or draft_content is required.' ];
          }

          $result = $this->core->pro->magic_fix->internal_links_step4( $source, $target_post );
          return [
            'success' => true,
            'data' => is_array( $result ) ? $result : [
              'post_id' => $target_post->ID,
              'post_title' => $target_post->post_title,
              'post_url' => get_permalink( $target_post ),
              'options' => [],
              'note' => 'No natural placement found.'
            ]
          ];

        // Google Search Console (Pro)
        case 'mwseo_gsc_status': {
          if ( !$this->core->pro || !$this->core->pro->search_console ) {
            return [ 'success' => false, 'error' => 'Search Console module is not available (Pro required).' ];
          }
          $gsc = $this->core->pro->search_console;
          $client_id = $this->core->get_option( 'google_analytics_client_id', '' );
          $client_secret = $this->core->get_option( 'google_analytics_client_secret', '' );

          if ( empty( $client_id ) || empty( $client_secret ) ) {
            return [
              'success' => true,
              'connected' => false,
              'summary' => '⚠️ Google OAuth credentials are not configured. Set google_analytics_client_id and google_analytics_client_secret in Settings. Those credentials are shared with Google Search Console.',
              'next_step' => 'Open Settings → Google → set Client ID and Client Secret from your Google Cloud Console OAuth client.'
            ];
          }

          if ( !$gsc->is_authenticated() ) {
            return [
              'success' => true,
              'connected' => false,
              'summary' => '⚠️ Not yet connected to Google Search Console. Open the authorization URL below in a browser, sign in, and authorize.',
              'auth_url' => $gsc->get_auth_url(),
              'next_step' => 'Open auth_url in a browser, authorize, then call mwseo_gsc_status again.'
            ];
          }

          $properties = $gsc->list_properties();
          $current_property = $gsc->get_property();

          if ( empty( $current_property ) ) {
            $suggestion = !empty( $properties ) ? $properties[0]['site_url'] : null;
            $summary = $suggestion
              ? sprintf( '🟡 Connected, but no property selected yet. Suggested: %s. Call mwseo_gsc_set_property to choose.', $suggestion )
              : '🟡 Connected, but no verified properties were returned by Google. Make sure your Google account owns at least one verified Search Console property.';
            return [
              'success' => true,
              'connected' => true,
              'property' => null,
              'available_properties' => $properties ?: [],
              'summary' => $summary,
              'next_step' => $suggestion ? "Call mwseo_gsc_set_property with property=\"$suggestion\"." : null
            ];
          }

          return [
            'success' => true,
            'connected' => true,
            'property' => $current_property,
            'available_properties' => $properties ?: [],
            'summary' => sprintf( '✅ Connected to %s. Run mwseo_gsc_quick_wins for ranked opportunities, mwseo_gsc_top_pages or mwseo_gsc_top_queries for exploration, or mwseo_gsc_post_pulse on any post_id.', $current_property )
          ];
        }

        case 'mwseo_gsc_set_property': {
          if ( !$this->core->pro || !$this->core->pro->search_console ) {
            return [ 'success' => false, 'error' => 'Search Console module is not available (Pro required).' ];
          }
          if ( empty( $args['property'] ) ) {
            return [ 'success' => false, 'error' => 'property is required.' ];
          }
          $this->core->pro->search_console->set_property( (string) $args['property'] );
          return [
            'success' => true,
            'property' => (string) $args['property'],
            'summary' => sprintf( '✅ Active property set to %s.', $args['property'] )
          ];
        }

        case 'mwseo_gsc_quick_wins': {
          if ( !$this->core->pro || !$this->core->pro->search_console ) {
            return [ 'success' => false, 'error' => 'Search Console module is not available (Pro required).' ];
          }
          $gsc = $this->core->pro->search_console;
          if ( !$gsc->is_authenticated() || ( !$gsc->get_property() && empty( $args['property'] ) ) ) {
            return [ 'success' => false, 'error' => 'Not connected to Google Search Console, or no property set. Run mwseo_gsc_status first, or pass a property argument.' ];
          }
          return $gsc->get_quick_wins( $args );
        }

        case 'mwseo_gsc_ai_performance': {
          if ( !$this->core->pro || !$this->core->pro->search_console ) {
            return [ 'success' => false, 'error' => 'Search Console module is not available (Pro required).' ];
          }
          $gsc = $this->core->pro->search_console;
          if ( !$gsc->is_authenticated() || ( !$gsc->get_property() && empty( $args['property'] ) ) ) {
            return [ 'success' => false, 'error' => 'Not connected to Google Search Console, or no property set. Run mwseo_gsc_status first, or pass a property argument.' ];
          }
          return $gsc->get_ai_performance( array_merge( [ 'limit' => 25 ], $args ) );
        }

        case 'mwseo_gsc_ai_overview_suspects': {
          if ( !$this->core->pro || !$this->core->pro->search_console ) {
            return [ 'success' => false, 'error' => 'Search Console module is not available (Pro required).' ];
          }
          $gsc = $this->core->pro->search_console;
          if ( !$gsc->is_authenticated() || ( !$gsc->get_property() && empty( $args['property'] ) ) ) {
            return [ 'success' => false, 'error' => 'Not connected to Google Search Console, or no property set. Run mwseo_gsc_status first, or pass a property argument.' ];
          }
          return $gsc->get_ai_overview_suspects( $args );
        }

        case 'mwseo_gsc_site_pulse': {
          if ( !$this->core->pro || !$this->core->pro->search_console ) {
            return [ 'success' => false, 'error' => 'Search Console module is not available (Pro required).' ];
          }
          $gsc = $this->core->pro->search_console;
          if ( !$gsc->is_authenticated() || ( !$gsc->get_property() && empty( $args['property'] ) ) ) {
            return [ 'success' => false, 'error' => 'Not connected to Google Search Console, or no property set. Run mwseo_gsc_status first, or pass a property argument.' ];
          }
          return [ 'success' => true, 'data' => $gsc->get_summary( $args ) ];
        }

        case 'mwseo_gsc_weekly_digest': {
          if ( !$this->core->pro || !$this->core->pro->search_console ) {
            return [ 'success' => false, 'error' => 'Search Console module is not available (Pro required).' ];
          }
          $gsc = $this->core->pro->search_console;
          if ( !$gsc->is_authenticated() || ( !$gsc->get_property() && empty( $args['property'] ) ) ) {
            return [ 'success' => false, 'error' => 'Not connected to Google Search Console, or no property set. Run mwseo_gsc_status first, or pass a property argument.' ];
          }
          return $gsc->get_weekly_digest( $args );
        }

        case 'mwseo_gsc_post_pulse': {
          if ( !$this->core->pro || !$this->core->pro->search_console ) {
            return [ 'success' => false, 'error' => 'Search Console module is not available (Pro required).' ];
          }
          if ( empty( $args['post_id'] ) ) {
            return [ 'success' => false, 'error' => 'post_id is required.' ];
          }
          $gsc = $this->core->pro->search_console;
          if ( !$gsc->is_authenticated() || ( !$gsc->get_property() && empty( $args['property'] ) ) ) {
            return [ 'success' => false, 'error' => 'Not connected to Google Search Console, or no property set. Run mwseo_gsc_status first, or pass a property argument.' ];
          }
          $days = isset( $args['days'] ) ? max( 7, min( 90, (int) $args['days'] ) ) : 28;
          $property = !empty( $args['property'] ) ? (string) $args['property'] : null;
          $debug = !empty( $args['debug'] );
          $result = $gsc->get_post_pulse( (int) $args['post_id'], $days, $property, $debug );
          if ( $result === false ) {
            return [ 'success' => false, 'error' => $gsc->get_last_error() ?: 'Unknown error' ];
          }
          return [ 'success' => true, 'data' => $result ];
        }

        case 'mwseo_gsc_top_queries': {
          if ( !$this->core->pro || !$this->core->pro->search_console ) {
            return [ 'success' => false, 'error' => 'Search Console module is not available (Pro required).' ];
          }
          $gsc = $this->core->pro->search_console;
          if ( !$gsc->is_authenticated() || ( !$gsc->get_property() && empty( $args['property'] ) ) ) {
            return [ 'success' => false, 'error' => 'Not connected to Google Search Console, or no property set. Run mwseo_gsc_status first, or pass a property argument.' ];
          }
          return [ 'success' => true, 'data' => $gsc->get_top_queries( $args ) ];
        }

        case 'mwseo_gsc_top_pages': {
          if ( !$this->core->pro || !$this->core->pro->search_console ) {
            return [ 'success' => false, 'error' => 'Search Console module is not available (Pro required).' ];
          }
          $gsc = $this->core->pro->search_console;
          if ( !$gsc->is_authenticated() || ( !$gsc->get_property() && empty( $args['property'] ) ) ) {
            return [ 'success' => false, 'error' => 'Not connected to Google Search Console, or no property set. Run mwseo_gsc_status first, or pass a property argument.' ];
          }
          return [ 'success' => true, 'data' => $gsc->get_top_pages( $args ) ];
        }

        // Redirections
        case 'mwseo_list_redirects':
        case 'mwseo_add_redirect':
        case 'mwseo_update_redirect':
        case 'mwseo_delete_redirect': {
          $mod = $this->core->redirects_module;
          if ( !$mod || !$this->core->get_option( 'redirects_enabled', false ) ) {
            return [ 'success' => false, 'error' => 'The Redirections module is not enabled in the SEO Engine settings.' ];
          }
          if ( isset( $args['enabled'] ) ) {
            $args['enabled'] = (int) rest_sanitize_boolean( $args['enabled'] );
          }
          if ( $tool === 'mwseo_list_redirects' ) {
            return [ 'success' => true, 'data' => $mod->list_redirects( $args ) ];
          }

          $current = [];
          if ( $tool !== 'mwseo_add_redirect' ) {
            $current = $mod->get_redirect( $args['id'] ?? 0 );
            if ( !$current ) {
              return [ 'success' => false, 'error' => 'Redirect not found. See mwseo_list_redirects for the IDs.' ];
            }
          }
          if ( $tool === 'mwseo_delete_redirect' ) {
            if ( !$mod->delete_redirects( [ $current['id'] ] ) ) {
              return [ 'success' => false, 'error' => 'The redirect could not be deleted.' ];
            }
            return [ 'success' => true, 'data' => [ 'deleted' => $current ] ];
          }

          $fields = array_intersect_key( $args, array_flip( [ 'source_url', 'target_url', 'status_code', 'match_type', 'enabled', 'notes' ] ) );
          // Two rules for the same source would compete, and only one would ever be used.
          $saved = $mod->save_redirect( $fields + $current, isset( $fields['source_url'] ) );
          if ( is_wp_error( $saved ) ) {
            return [ 'success' => false, 'error' => $saved->get_error_message() ];
          }
          if ( !empty( $saved['skipped'] ) ) {
            return [ 'success' => false, 'error' => "Nothing was saved: redirect {$saved['id']} already has this source. Change that one with mwseo_update_redirect." ];
          }
          return [ 'success' => true, 'data' => $saved ];
        }

        // AI Visibility
        case 'mwseo_ai_visibility_brands': {
          $mod = $this->core->ai_visibility();
          if ( !$mod || !$mod->is_enabled() ) {
            return [ 'success' => false, 'error' => 'AI Visibility is not enabled.' ];
          }
          $brands = array();
          foreach ( $mod->list_brands() as $b ) {
            $m = isset( $b['metrics'] ) ? $b['metrics'] : array();
            $providers = array();
            foreach ( (array) ( isset( $b['by_provider'] ) ? $b['by_provider'] : array() ) as $p ) {
              $providers[ $p['provider'] ] = $p['mentions'] > 0
                ? ( $p['rank'] !== null ? 'rank #' . $p['rank'] : 'mentioned' )
                : 'not mentioned';
            }
            $brands[] = array(
              'brand_id'     => $b['id'],
              'name'         => $b['name'],
              'url'          => $b['url'],
              'score'        => $b['score'],
              'providers'    => $providers,
              'mentions'     => isset( $m['mentions'] ) ? $m['mentions'] : 0,
              'citations'    => isset( $m['citations'] ) ? $m['citations'] : 0,
              'checks'       => isset( $m['total'] ) ? $m['total'] : 0,
              'sentiment'    => isset( $m['sentiment'] ) ? $m['sentiment'] : null,
              'confused'      => $m['confused'] ?? 0,
              'confused_with' => $m['confused_with'] ?? array(),
              'wrong_address_answers' => $m['lost'] ?? 0,
              'wrong_addresses' => $m['wrong_addresses'] ?? array(),
              'named_elsewhere' => $m['elsewhere'] ?? 0,
              'last_scan_at' => $b['last_scan_at'],
            );
          }
          return [ 'success' => true, 'data' => array(
            'brands' => $brands,
            'note'   => 'Scores measure what AI models answer from memory, or after a web search for the providers where it is on (never Gemini). "confused" is how many checks took the brand for a namesake, "confused_with" which ones. "wrong_addresses" are web addresses the answers give for the brand that are not its own: people who follow them never arrive. "named_elsewhere" is how many answers to questions about the other tracked brands name it too; these do not count in the score. A score of 0 means the brand was never mentioned. "mentions" is how many checks named the brand, "citations" how many also linked to it: a mention without a citation rarely turns into a click.',
          ) ];
        }

        case 'mwseo_ai_visibility_detail': {
          $mod = $this->core->ai_visibility();
          if ( !$mod || !$mod->is_enabled() ) {
            return [ 'success' => false, 'error' => 'AI Visibility is not enabled.' ];
          }
          $brand_id = isset( $args['brand_id'] ) ? intval( $args['brand_id'] ) : 0;
          $brand = $mod->get_brand( $brand_id );
          if ( !$brand ) {
            return [ 'success' => false, 'error' => 'Brand not found.' ];
          }
          return [ 'success' => true, 'data' => array(
            'brand'       => array(
              'brand_id' => $brand['id'],
              'name'     => $brand['name'],
              'url'      => $brand['url'],
              'score'    => $brand['score'],
              'confused'      => $brand['metrics']['confused'],
              'confused_with' => $brand['metrics']['confused_with'],
              'wrong_addresses' => $brand['metrics']['wrong_addresses'],
            ),
            'queries'     => $mod->get_brand_queries( $brand_id ),
            'competitors' => $mod->get_brand_competitors( $brand_id ),
            'timeseries'  => $mod->get_brand_timeseries( $brand_id ),
            // Named in answers to questions about the other brands. The full answers are on the screen.
            'named_elsewhere' => array_map( function( $row ) { unset( $row['raw_answer'] ); return $row; }, $mod->get_brand_elsewhere( $brand_id ) ),
          ) ];
        }

        case 'mwseo_ai_visibility_suggest_questions': {
          $mod = $this->core->ai_visibility();
          if ( !$mod || !$mod->is_enabled() ) {
            return [ 'success' => false, 'error' => 'AI Visibility is not enabled.' ];
          }
          $questions = $mod->generate_queries( array(
            'name'        => isset( $args['name'] ) ? (string) $args['name'] : '',
            'description' => isset( $args['description'] ) ? (string) $args['description'] : '',
            'competitors' => isset( $args['competitors'] ) ? $args['competitors'] : array(),
          ) );
          if ( is_wp_error( $questions ) ) {
            return [ 'success' => false, 'error' => $questions->get_error_message() ];
          }
          return [ 'success' => true, 'data' => array(
            'questions' => $questions,
            'note'      => 'Nothing was created. Pass an edited list as the "questions" argument of mwseo_ai_visibility_add_brand.',
          ) ];
        }

        case 'mwseo_ai_visibility_add_brand': {
          $mod = $this->core->ai_visibility();
          if ( !$mod || !$mod->is_enabled() ) {
            return [ 'success' => false, 'error' => 'AI Visibility is not enabled.' ];
          }
          $name = isset( $args['name'] ) ? trim( (string) $args['name'] ) : '';
          if ( $name === '' ) {
            return [ 'success' => false, 'error' => 'A brand or product name is required.' ];
          }
          $questions = ( isset( $args['questions'] ) && is_array( $args['questions'] ) ) ? $args['questions'] : array();
          $generated = false;
          if ( empty( $questions ) ) {
            $questions = $mod->generate_queries( array(
              'name'        => $name,
              'description' => isset( $args['description'] ) ? (string) $args['description'] : '',
              'competitors' => isset( $args['competitors'] ) ? $args['competitors'] : array(),
            ) );
            if ( is_wp_error( $questions ) ) {
              return [ 'success' => false, 'error' => 'Could not generate questions: ' . $questions->get_error_message() ];
            }
            $generated = true;
          }
          $brand = $mod->save_brand( array(
            'name'        => $name,
            'url'         => isset( $args['url'] ) ? (string) $args['url'] : '',
            'description' => isset( $args['description'] ) ? (string) $args['description'] : '',
            'competitors' => isset( $args['competitors'] ) ? $args['competitors'] : array(),
            'queries'     => $questions,
            'enabled'     => 1,
          ) );
          if ( is_wp_error( $brand ) ) {
            return [ 'success' => false, 'error' => $brand->get_error_message() ];
          }
          return [ 'success' => true, 'data' => array(
            'brand_id'            => $brand['id'],
            'name'                => $brand['name'],
            'url'                 => $brand['url'],
            'questions'           => $brand['queries'],
            'questions_generated' => $generated,
            'next'                => 'The brand has no data yet. Run mwseo_ai_visibility_scan with this brand_id to score it.',
          ) ];
        }

        case 'mwseo_ai_visibility_scan': {
          $mod = $this->core->ai_visibility();
          if ( !$mod || !$mod->is_enabled() ) {
            return [ 'success' => false, 'error' => 'AI Visibility is not enabled.' ];
          }
          $brand_id = isset( $args['brand_id'] ) ? intval( $args['brand_id'] ) : 0;
          $plan = $mod->build_scan_plan( $brand_id );
          if ( is_wp_error( $plan ) ) {
            return [ 'success' => false, 'error' => $plan->get_error_message() ];
          }
          $brand = $mod->get_brand( $brand_id );
          $total = (int) $plan['total'];
          $batch = isset( $args['batch'] ) ? preg_replace( '/[^a-zA-Z0-9_]/', '', (string) $args['batch'] ) : '';

          // The dry run is the guard: a scan is one paid AI call per unit, so the
          // first call never spends anything. Resuming a batch is already confirmed.
          if ( $batch === '' && empty( $args['confirm'] ) ) {
            $surfaces = array();
            foreach ( $plan['units'] as $u ) {
              $label = $u['surface']['provider'] . ' / ' . $u['surface']['label'];
              $surfaces[ $label ] = true;
            }
            $estimate = $mod->estimate_scan_cost( $total );
            return [ 'success' => true, 'data' => array(
              'dry_run'            => true,
              'brand'              => $brand['name'],
              'questions'          => count( $brand['queries'] ),
              'surfaces'           => array_keys( $surfaces ),
              'units'              => $total,
              'estimated_cost_usd' => $estimate,
              'cost_basis'         => $estimate === null
                ? 'Unknown: no provider on this site has ever reported a price, so the only honest figure is the number of paid calls above.'
                : 'Average cost of the units already scanned on this site.',
              'note'               => 'Nothing was scanned. Each unit is one paid AI call. Call again with confirm set to true to start, then keep calling with the returned batch and next_offset until remaining is 0.',
            ) ];
          }

          if ( $batch === '' ) { $batch = $plan['batch']; }
          $offset = isset( $args['offset'] ) ? max( 0, intval( $args['offset'] ) ) : 0;
          $max = isset( $args['max_units'] ) ? intval( $args['max_units'] ) : 6;
          $max = max( 1, min( 20, $max ) );
          $slice = array_slice( $plan['units'], $offset, $max );

          $results = array();
          $cost = 0;
          foreach ( $slice as $unit ) {
            $one = $mod->scan_one( $brand_id, $unit['query'], $unit['surface'], $batch );
            if ( is_wp_error( $one ) ) {
              // Keep what already ran: the batch is resumable from where it stopped.
              return [ 'success' => false, 'error' => $one->get_error_message()
                . ' Scan stopped after ' . count( $results ) . ' unit(s). Resume with batch "' . $batch
                . '" and offset ' . ( $offset + count( $results ) ) . '.' ];
            }
            if ( $one['cost'] !== null ) { $cost += (float) $one['cost']; }
            $results[] = array(
              'question'  => $one['query'],
              'provider'  => $one['provider'],
              'mentioned' => $one['mentioned'],
              'rank'      => $one['rank'],
              'cited'     => $one['cited'],
            );
          }

          $offset += count( $slice );
          $remaining = max( 0, $total - $offset );
          $data = array(
            'batch'       => $batch,
            'scanned'     => $offset,
            'total'       => $total,
            'remaining'   => $remaining,
            'cost_usd'    => round( $cost, 5 ),
            'results'     => $results,
          );
          if ( $remaining > 0 ) {
            $data['next_offset'] = $offset;
            $data['next'] = 'Call mwseo_ai_visibility_scan again with the same brand_id, batch "' . $batch . '", offset ' . $offset . ' and confirm true.';
          }
          else {
            $brand = $mod->finalize_scan( $brand_id );
            $data['done'] = true;
            $data['score'] = $brand['score'];
            $data['next'] = 'Scan complete. Use mwseo_ai_visibility_detail for the per-question breakdown.';
          }
          return [ 'success' => true, 'data' => $data ];
        }

        case 'mwseo_ai_visibility_delete_brand': {
          $mod = $this->core->ai_visibility();
          if ( !$mod || !$mod->is_enabled() ) {
            return [ 'success' => false, 'error' => 'AI Visibility is not enabled.' ];
          }
          $brand_id = isset( $args['brand_id'] ) ? intval( $args['brand_id'] ) : 0;
          $brand = $mod->get_brand( $brand_id );
          if ( !$brand ) {
            return [ 'success' => false, 'error' => 'Brand not found.' ];
          }
          if ( empty( $args['confirm'] ) ) {
            return [ 'success' => true, 'data' => array(
              'deleted'  => false,
              'brand_id' => $brand['id'],
              'name'     => $brand['name'],
              'score'    => $brand['score'],
              'note'     => 'Nothing was deleted. This would permanently remove the brand and its whole scan history. Call again with confirm set to true.',
            ) ];
          }
          $mod->delete_brand( $brand_id );
          return [ 'success' => true, 'data' => array(
            'deleted'  => true,
            'brand_id' => $brand['id'],
            'name'     => $brand['name'],
          ) ];
        }

        // Post Management
        case 'mwseo_skip_post':
          $post = get_post( $args['post_id'] );
          if ( !$post ) {
            return [ 'success' => false, 'error' => 'Post not found' ];
          }

          $skip = $args['skip'] ?? true;

          if ( $skip ) {
            update_post_meta( $post->ID, '_mwseo_status', 'skip' );
            $message = 'Post marked to skip SEO analysis';
          } else {
            delete_post_meta( $post->ID, '_mwseo_status', 'skip' );
            $message = 'Post unmarked from skip list';
          }

          return [
            'success' => true,
            'data' => [
              'post_id' => $post->ID,
              'skipped' => $skip
            ],
            'message' => $message
          ];
      }
    }
    catch ( Exception $e ) {
      return [ 'success' => false, 'error' => $e->getMessage() ];
    }

    return $result;
  }
}