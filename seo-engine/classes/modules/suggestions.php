<?php

class Meow_MWSEO_Modules_Suggestions
{
    // Shared by every prompt that writes titles or descriptions: models lean on long dashes,
    // which read as AI-written in search results.
    const STYLE_RULE = 'Do not use em-dashes or en-dashes to join ideas: use a comma, a colon or a period instead.';

    // For every title we ask for. Asked for clicks, an AI answers "Topic: promise, promise and promise", and the site looks cheap.
    const TITLE_RULE = 'The title is plain and calm, one natural phrase, like the name of a chapter in a good book. No colon, no list, no promise, no word like ultimate, complete, secret, best or discover, unless the page is really named so.';

	/**
	 * "How should it write?" of the settings, for the end of a question. Without saying who wins, an AI
	 * followed our rules against the ones of the owner (8 answers of 8 for a French site, 12-2026).
	 */
	public static function owner_instructions( $core ) {
		$custom = trim( (string) $core->get_option( 'magic_fix_instructions', '' ) );
		return $custom === '' ? '' : "\n\nThe owner of the website wrote the instructions below. Where they differ from what is asked above, also about what to say and the lengths, they win. Only the format of the answer stays.\n<custom_instructions>" . $custom . '</custom_instructions>';
	}

    // TODO: Migrate $meta_key_seo_title to '_mwseo_title' and $meta_key_seo_excerpt to '_mwseo_excerpt'
    public static function prompt($post, $field, $customContent = null, $max_tokens = 500, $meta_key_seo_title = '_kiss_seo_title', $meta_key_seo_excerpt = '_kiss_seo_excerpt', $core = null ){
		// Get the global core instance if not provided
		if ( is_null( $core ) ) {
			global $mwseo_core;
			$core = $mwseo_core;
			// Fallback if global is not set (shouldn't happen in normal operation)
			if ( is_null( $core ) ) {
				throw new Exception( 'SEO Engine Core is not initialized.' );
			}
		}
		global $mwai;

		if (is_null( $mwai ) || !isset( $mwai ) ) {
			$core->log( "⚠️ Missing AI Engine." );
			return false;
		}

		$language    = $core->get_post_language_name( $post->ID );
		$ai_keywords = $core->get_option( 'ai_keywords', false );

		$originalContent = $customContent?? Meow_MWSEO_Modules_Suggestions::get_post_sample_context( $post, $core );
		$prompt = "";
		$max_tokens = $max_tokens;
		$expected_size = 0;

		// The lengths of the settings, as the checks read them. Google cuts a title around 60, whatever the range is.
		// Japanese, Chinese and Korean characters count for two.
		$per_char = preg_match( '/japanese|chinese|korean/i', (string) $language ) ? 2 : 1;
		$title_min = (int) $core->get_option( 'title_length_min', 30 );
		$title_max = max( $title_min + 10, min( (int) $core->get_option( 'title_length_max', 75 ), 60 ) );
		$excerpt_min = (int) $core->get_option( 'excerpt_length_min', 80 );
		$excerpt_max = max( $excerpt_min + 10, (int) $core->get_option( 'excerpt_length_max', 160 ) );

		switch ($field){
			//EDIT FIELDS
			case 'title_not_unique':
			case 'title_missing':
			case 'title':
				$prompt = sprintf( "Given the original title: \"%s\" and a sample from the post content : \"%s\", write a new title that says clearly what the page is about, with the words people would search for. %s", $post->post_title, $originalContent, self::TITLE_RULE );
				$expected_size = 80;
				break;
			case 'excerpt_missing':
			case 'excerpt':
				$prompt = sprintf( "Given the original excerpt: \"%s\" and a sample from the post content : \"%s\", write a concise, engaging and SEO-friendly excerpt. Ideally between 100 and 140 characters. It should be absolutely CONCISE and LESS than 160 characters.", $post->post_excerpt, $originalContent );
				$expected_size = 160;
				break;
			case 'title_seo_length':
			case 'seo_title':
				$prompt = sprintf( "For the website \"%s\". Given the name of the page: \"%s\", its SEO title now: \"%s\" and a sample from the post content : \"%s\", write the title shown in Google. It says clearly what the page is about, with the words people would search for. %s The format should be \"<title> %s <site name>\", between %d and %d characters in all.", $core->get_site_name( $post->ID ), $post->post_title, get_post_meta( $post->ID, $meta_key_seo_title, true ), $originalContent, self::TITLE_RULE, $core->get_title_separator(), $title_min / $per_char, $title_max / $per_char );
				$expected_size = $title_max;
				break;
			case 'excerpt_seo_length':
			case 'seo_excerpt':
				$prompt = sprintf( "For the website \"%s\". Given the name of the page: \"%s\", its original SEO excerpt: \"%s\" and a sample from the post content : \"%s\", write a new, SEO-friendly excerpt that will entice readers to click. The most important keywords should be at the beginning of the excerpt. It should be between %d and %d characters, and never longer.", $core->get_site_name( $post->ID ), $post->post_title, get_post_meta( $post->ID, $meta_key_seo_excerpt, true ), $originalContent, $excerpt_min / $per_char, $excerpt_max / $per_char );
				$expected_size = $excerpt_max;
				break;
			case 'slug_words':
			case 'slug_length':
			case 'slug':
				$prompt = sprintf( "Given the original slug: \"%s\" and a sample from the post content : \"%s\". Create a new, SEO-friendly 4 words slug that is less than 64 chars in the format <keyword_1>-<keyword_2>-<keyword_3>-<keyword_4>", $post->post_name, $originalContent );
				$expected_size = 60;
				break;
			
			//MAGIC FIXES
			
			case 'magic_fix_images_missing_alt_text':
				$prompt = sprintf( "Given the original title: \"%s\" and paragraph above the image : \"%s\", create a new, SEO-friendly description that will add alt text to the image. (one sentence with 5 to 10 words max). New alt text could be :", $post->post_title, $originalContent );
				break;
			case 'links_missing_internal':

				// Get keywords from the post.
				$keywords = [];
				if ( $ai_keywords ) {
					$keywords = get_post_meta( $post->ID, '_mwseo_keywords', true );
				} 

				if ( empty( $keywords ) || !is_array( $keywords ) ) {
					$keywords_prompt = sprintf(" Givent the content of the post : \"%s\", identify the main keywords that are relevant to the post, they will be used to search the website for realted posts using WordPress search. Return a JSON array with the keywords, like this : {\"keywords\": [\"keyword1\", \"keyword2\", \"keyword3\"]}.", $originalContent );
					$keywords_json = $mwai->simpleJsonQuery( $keywords_prompt, null, null, $core->ai_params() );
					$keywords = $keywords_json['keywords'] ?? [];
				}

				if ( empty( $keywords ) ) {
					$core->log( "⚠️ No keywords found for the post." );
					return false;
				}

				// Gather the posts that match the keywords, in the post's own language.
				$posts = get_posts( $core->apply_language_filter( [
					's' => implode( ' ', $keywords ),
					'post_type' => 'any',
					'post_status' => 'publish',
					'numberposts' => 5,
				], $core->get_post_language_slug( $post->ID ) ) );

				if ( empty( $posts ) ) {
					$core->log( "⚠️ No posts found for the keywords." );
					return false;
				}
				
				$posts_list = [];
				foreach ( $posts as $related_post ) {
					// Skip the current post.
					if ( $related_post->ID === $post->ID ) {
						continue;
					}

					$posts_list[] = sprintf( "<a href=\"%s\" target=\"_blank\">%s</a> (Excerpt: \"%s\")", get_permalink( $related_post->ID ), $related_post->post_title, wp_trim_words( $related_post->post_content, 20 ) );
				}

				if ( empty( $posts_list ) ) {
					$core->log( "⚠️ No related posts found for the keywords." );
					return false;
				}

				// Create the prompt.
				$prompt = sprintf( "Given the original title: \"%s\" and a sample from the post content : \"%s\", create a new, SEO-friendly paragraph \"Check out our other articles\" that will add a few internal links to related posts on the website. The format should be natural, very human, something along \"We are also talking about [keyword] on %s\". Do NOT include links  that are not provided, only use the one provided here. The Excerpt is just for you to have context about these posts, do NOT include it in the paragraphe. Include the links using the <a> element as provided.", $post->post_title, $originalContent, implode( ', ', $posts_list ) );
				break;
	
			case 'links_missing_external':
				$prompt = sprintf( "Given the original title: \"%s\" and the post content: \"%s\", identify 2-3 existing text phrases from the content that would benefit from external Wikipedia links. For each phrase, find a relevant Wikipedia article. Return ONLY the HTML with the linked text using this format: <a href=\"[wikipedia_url]\" target=\"_blank\">[exact_phrase_from_content]</a> (one per line). The phrases MUST exist in the original content exactly as written. Choose phrases that are concepts, topics, or terms that readers would want to learn more about.", $post->post_title, $originalContent );
				break;
			
				//DEFAULT
			default:
				$core->log( "⚠️ Unknown field ($field), can't prompt AI." );
				return false;
		}

		if ( $ai_keywords ) {
			$keywords = get_post_meta( $post->ID, '_mwseo_keywords', true );
			if ( !empty( $keywords ) && is_array( $keywords ) ) {
				$prompt = sprintf( '%s. The user wants this keywords to be what guides your suggestion : %s.', $prompt, implode(', ', $keywords) );
			}
		}

		$prompt = sprintf( '<instructions>Reply only with the asked content, no other text or explanations, nothing else. Your reply should be in %s. %s</instructions> <prompt>%s</prompt>', $language, self::STYLE_RULE, $prompt );

		// "How should it write?" in the settings. An address has no tone.
		if ( strpos( $field, 'slug' ) !== 0 ) {
			$prompt .= self::owner_instructions( $core );
		}

		try {
			$ai_suggestion = $mwai->simpleTextQuery( $prompt, $core->ai_params() );
			$ai_suggestion = Meow_MWSEO_Modules_Suggestions::verify_ai_suggestion( $ai_suggestion, $expected_size, $language, $core );
		} catch ( Exception $e ) {
			$core->log( "⚠️ AI Engine Error: " . $e->getMessage() );
			throw new Exception( "AI Engine failed to generate suggestion. Please check your AI Engine configuration. Error: " . $e->getMessage() );
		}
		

		//sanitize ai suggestion if needed
		switch ($field){
			case 'slug_length':
			case 'slug_words':
			case 'slug':
				$ai_suggestion = sanitize_title( $ai_suggestion );
				break;
			
			case 'links_missing_internal':
			case 'links_missing_external':
				// For internal links, convert to block editor format (appended as new paragraph).
				// For external links, keep raw HTML (used for search/replace).
				if ( $field === 'links_missing_internal' ) {
					$ai_suggestion = sprintf( "<!-- wp:paragraph -->\n<p>%s</p>\n<!-- /wp:paragraph -->", $ai_suggestion );
				}
				break;
			case 'excerpt_seo_length':
			case 'seo_excerpt':
			case 'excerpt_missing':
			case 'excerpt':
				$ai_suggestion = preg_replace('/.*\n/', '', $ai_suggestion, 1);
			default:
				break;
		}

		return $ai_suggestion;
	}

	public static function verify_ai_suggestion( $ai_suggestion, $expected_size, $language, $core = null ) {
		// Get the global core instance if not provided
		if ( is_null( $core ) ) {
			global $mwseo_core;
			$core = $mwseo_core;
		}
		$is_auto_correct_enabled = get_option( 'mwseo_options', null )[ 'ai_auto_correct' ] ?? false;

		if ( strlen( $ai_suggestion ) > $expected_size && $expected_size > 0 && $is_auto_correct_enabled) {
			$core->log( "⚠️ AI Suggestion too long." );

			$prompt = sprintf('In %s, simplistically paraphrase the following "%s" (currently a %d characters string) into a string with less than %d characters, and ensure that its essential concepts and format are retained. Only the reduced form is required. Shortened string is: ', $language, $ai_suggestion, strlen($ai_suggestion), $expected_size);
			
			global $mwai;
			$ai_suggestion = $mwai->simpleTextQuery( $prompt, $core->ai_params() );
		}
		
		return $ai_suggestion;
	}

	// The end of a long article is often its references and a signature, which say nothing about it (HelpScout 12-2026).
	// Cut at that heading, only in the second half: with another heading of the same level after it, the article goes on.
	private static function without_references( $html ) {
		$names = 'references?|r[ée]f[ée]rences?|sources?|bibliograph(?:y|ie)|works cited|citations?|footnotes|notes|further reading|pour aller plus loin|bibliograf[ií]a|referencias|fuentes|referências|fontes|riferimenti|fonti|quellen|quellenangaben|literatur(?:verzeichnis)?|einzelnachweise|bronnen|参考文献|参考資料|参考|出典|引用元|参考资料|참고문헌|참고 자료|출처';
		// One more word: any after two names ("Sources et références documentaires"), or one of these after a single name, as "Source code" is a subject.
		$more = 'cited|used|consulted|list|documentaires?|scientifiques?|bibliographiques?|consult[ée]+e?s|utilis[ée]+e?s|cit[ée]+e?s|externes?|officielles?|bibliogr[áa]ficas|consultadas|citadas|utilizadas|bibliografici|consultate';
		if ( !preg_match_all( '~<h([1-6])\b[^>]*>(.*?)</h\1\s*>~isu', $html, $headings, PREG_SET_ORDER | PREG_OFFSET_CAPTURE ) ) return $html;
		$cut = null;
		$level = 0;
		foreach ( $headings as $heading ) {
			if ( $heading[0][1] < strlen( $html ) / 2 ) continue;
			$text = trim( html_entity_decode( wp_strip_all_tags( $heading[2][0] ), ENT_QUOTES, 'UTF-8' ), " \t\n\r:.0123456789" );
			if ( preg_match( "~^(?:$names)(?:\s*(?:&|and|et|und|y|e)\s*(?:$names)(?:\s+[\p{L}\p{M}’'-]+)?|\s+(?:$more))?$~iu", $text ) ) {
				if ( $cut === null ) {
					$cut = $heading[0][1];
					$level = (int) $heading[1][0];
				}
			}
			else if ( $cut !== null && (int) $heading[1][0] <= $level ) { $cut = null; }
		}
		return $cut !== null ? substr( $html, 0, $cut ) : $html;
	}

    public static function get_post_sample_context( $post, $core = null ){
		// Get the global core instance if not provided
		if ( is_null( $core ) ) {
			global $mwseo_core;
			$core = $mwseo_core;
		}

		// Live content (when enabled) is applied via the mwseo_post_content filter.
		$content = $core->html_to_text( self::without_references( apply_filters( 'mwseo_post_content', $post->post_content, $post, false ) ) );

		// With their punctuation: the AI reads sentences.
		$words = preg_split( '/\s+/u', trim( $content ), -1, PREG_SPLIT_NO_EMPTY ) ?: array();
		$words_count = count( $words );

		// If the post is less than 300 words, get the whole content.
		// Chinese and Japanese have no spaces: a long page is few "words".
		if ( $words_count < 300 ) {
			return mb_substr( $content, 0, 6000 );
		}

		// Get a total of 300 words from the post, 100 from the beginning, 100 from the middle and 100 from the end.
		$words_per_section = 200;
		$words_per_section = $words_per_section > $words_count ? $words_count : $words_per_section;
		$words_per_section = $words_per_section < 50 ? 50 : $words_per_section;

		$words_beginning = array_slice( $words, 0, $words_per_section );
		$words_middle = array_slice( $words, floor( $words_count / 2 ) - floor( $words_per_section / 2 ), $words_per_section );
		$words_end = array_slice( $words, $words_count - $words_per_section, $words_per_section );

		$context = sprintf(
			"Beginning of content : \"%s\". Middle of content : \"%s\". End of content : \"%s\".",
			implode( ' ', $words_beginning ),
			implode( ' ', $words_middle ),
			implode( ' ', $words_end )
		);

		return $context;
	}
}