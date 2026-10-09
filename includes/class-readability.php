<?php
/**
 * Editorial readability guidance and conservative pre-publication checks.
 *
 * These checks approximate (and do not impersonate) Yoast SEO's language-aware
 * JavaScript analysis. Never alter content by splitting HTML at arbitrary points.
 */
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! class_exists( 'YAMANDU_Readability' ) ) {
    final class YAMANDU_Readability {
        public static function guidance( $locale ) {
            $lang = strtolower( substr( (string) $locale, 0, 2 ) );
            $examples = array(
                'pt' => 'Por isso; no entanto; além disso; portanto; entretanto; assim; em contrapartida; por outro lado; enquanto; porque; ou seja; ainda assim; em seguida.',
                'es' => 'Por eso; sin embargo; además; por tanto; en cambio; por otro lado; mientras tanto; porque; es decir; asimismo.',
                'en' => 'Therefore; however; moreover; furthermore; as a result; in contrast; for example; meanwhile; because; consequently; nevertheless.',
            );
            $transitions = isset( $examples[ $lang ] ) ? $examples[ $lang ] : $examples['en'];
            return "\nREADABILITY (Yoast SEO-aware; mandatory for article BODY, never sacrifice accuracy):\n"
                . "- Use direct, active-voice sentences with a clear actor and verb. Target under 8% passive constructions, especially in factual reporting; preserve passive voice only where actor is genuinely unknown or irrelevant. Never manufacture an actor.\n"
                . "- Aim for at least 35% of prose sentences to contain a NATURAL, semantically appropriate transition word or phrase. Match the exact language and logical relationship, vary transitions, never sprinkle connectors randomly. Examples for this locale: {$transitions}\n"
                . "- Prefer 10–18 words per sentence; aim for no more than 20% of sentences over 20 words. Divide long clauses into clear sentences while keeping necessary nuance, source attribution and technical precision. Vary sentence openings.\n"
                . "- Use concise paragraphs, usually 35–80 words; keep every ordinary paragraph under 120 words (Yoast warns above 150). One main idea per paragraph. Do not use artificial one-sentence paragraphs throughout.\n"
                . "- Divide long articles into informative, non-repetitive H2/H3 sections, usually within 180–250 words of body text per section (never above 300 when natural). Follow an explicitly supplied outline.\n"
                . "- Keep quotes word-for-word, with correct attribution; don't rewrite exact quotations to satisfy readability metrics. Avoid fact loss, simplistic claims, fake transitions or repetitive stock phrases.\n"
                . "- Before returning, silently audit the FINAL HTML: active voice, logical transitions, sentence length, paragraph length, headings, grammatical clarity and readability. Revise inside the initial response until the text meets these targets without padding or losing information. Return only the requested format.\n";
        }

        private static function plain( $html ) {
            $text = html_entity_decode( strip_tags( (string) $html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
            return trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
        }

        private static function words( $text ) {
            preg_match_all( '/[\p{L}\p{N}]+(?:[’\x{0027}-][\p{L}\p{N}]+)*/u', (string) $text, $hits );
            return isset( $hits[0] ) ? count( $hits[0] ) : 0;
        }

        private static function prose_blocks( $html ) {
            $html = (string) $html;
            $blocks = array();
            if ( preg_match_all( '~<(p|li)\b[^>]*>(.*?)</\1\s*>~isu', $html, $match ) ) {
                foreach ( $match[2] as $segment ) {
                    $text = self::plain( $segment );
                    if ( $text !== '' ) {
                        $blocks[] = $text;
                    }
                }
                return $blocks;
            }
            $html = preg_replace( '~</(?:p|div|li|h[1-6]|blockquote)>|<br\s*/?>~iu', "\n\n", $html );
            foreach ( preg_split( '/\n\s*\n/u', (string) $html ) as $segment ) {
                $text = self::plain( $segment );
                if ( $text !== '' ) {
                    $blocks[] = $text;
                }
            }
            return $blocks;
        }

        private static function transitions( $lang ) {
            $map = array(
                'pt' => array( 'além disso', 'ainda assim', 'apesar disso', 'apesar de', 'ao contrário', 'ao mesmo tempo', 'assim', 'com isso', 'contudo', 'dessa forma', 'desse modo', 'depois', 'em contrapartida', 'em primeiro lugar', 'em seguida', 'enquanto', 'entretanto', 'no entanto', 'ou seja', 'por exemplo', 'por isso', 'por outro lado', 'porque', 'portanto', 'porém', 'já que', 'visto que', 'mas', 'embora', 'logo', 'consequentemente', 'antes disso', 'além de', 'também' ),
                'en' => array( 'in addition', 'as a result', 'on the other hand', 'for example', 'in contrast', 'in other words', 'even though', 'because', 'however', 'therefore', 'moreover', 'furthermore', 'meanwhile', 'consequently', 'nevertheless', 'although', 'also', 'first', 'second', 'finally', 'instead', 'thus', 'but', 'yet', 'otherwise', 'afterward' ),
                'es' => array( 'además', 'sin embargo', 'por lo tanto', 'por tanto', 'por eso', 'por ejemplo', 'en cambio', 'mientras tanto', 'por otro lado', 'es decir', 'aunque', 'porque', 'asimismo', 'no obstante', 'así', 'también', 'pero', 'después', 'en consecuencia', 'finalmente' ),
            );
            return isset( $map[ $lang ] ) ? $map[ $lang ] : array();
        }

        public static function analyze( $html, $locale ) {
            $lang = strtolower( substr( (string) $locale, 0, 2 ) );
            $blocks = self::prose_blocks( $html );
            $sentences = 0;
            $long = 0;
            $passive = 0;
            $transitions = 0;
            $max_paragraph = 0;
            $long_paragraphs = 0;
            $transitional = self::transitions( $lang );
            foreach ( $blocks as $text ) {
                $w = self::words( $text );
                $max_paragraph = max( $max_paragraph, $w );
                if ( $w > 120 ) {
                    $long_paragraphs++;
                }
                // Sentence punctuation is not a perfect linguistic tokenizer; abbreviations
                // and site-specific typography are evaluated by Yoast in the editor itself.
                $parts = preg_split( '/(?<=[.!?])\s+(?=[\p{Lu}\p{N}“"\x{2018}(])/u', $text );
                if ( ! is_array( $parts ) ) {
                    continue;
                }
                foreach ( $parts as $sentence ) {
                    $sentence = trim( $sentence );
                    if ( self::words( $sentence ) < 3 ) {
                        continue;
                    }
                    $sentences++;
                    if ( self::words( $sentence ) > 20 ) {
                        $long++;
                    }
                    foreach ( $transitional as $term ) {
                        if ( preg_match( '/(?<![\p{L}])' . preg_quote( $term, '/' ) . '(?![\p{L}])/iu', $sentence ) ) {
                            $transitions++;
                            break;
                        }
                    }
                    if ( $lang === 'pt' && preg_match( '/\b(?:foi|foram|será|serão|são|era|eram|é|seria|seriam|tem sido|têm sido)\s+(?:\p{L}+\s+){0,1}\p{L}+(?:ado|ada|ados|adas|ido|ida|idos|idas)\b/iu', $sentence ) ) {
                        $passive++;
                    } elseif ( $lang === 'en' && preg_match( '/\b(?:is|are|was|were|been|being|be)\s+(?:\w+\s+)?(?:\w+ed|\w+en|built|made|found|given|shown|known|held|sent|written)\b/iu', $sentence ) ) {
                        $passive++;
                    } elseif ( $lang === 'es' && preg_match( '/\b(?:fue|fueron|es|son|será|serán|era|eran)\s+\p{L}+(?:ado|ada|ados|adas|ido|ida|idos|idas)\b/iu', $sentence ) ) {
                        $passive++;
                    }
                }
            }
            $transition_pct = $sentences ? 100 * $transitions / $sentences : 0;
            $passive_pct    = $sentences ? 100 * $passive / $sentences : 0;
            $long_pct       = $sentences ? 100 * $long / $sentences : 0;
            $known_lang     = in_array( $lang, array( 'pt', 'en', 'es' ), true );
            $issues = array();
            if ( $sentences >= 8 && $known_lang && $transition_pct < 32 ) {
                $issues[] = 'transitions';
            }
            if ( $sentences >= 8 && $known_lang && $passive_pct > 8 ) {
                $issues[] = 'passive';
            }
            if ( $sentences >= 8 && $long_pct > 20 ) {
                $issues[] = 'sentences';
            }
            if ( $long_paragraphs > 0 ) {
                $issues[] = 'paragraphs';
            }
            $score = max( 0, 32 - $transition_pct ) * ( $known_lang ? 1.6 : 0 )
                + max( 0, $passive_pct - 8 ) * ( $known_lang ? 1.6 : 0 )
                + max( 0, $long_pct - 20 ) * 1.3
                + $long_paragraphs * 25;
            return array(
                'sentences'        => $sentences,
                'words'            => self::words( self::plain( $html ) ),
                'transition_pct'   => round( $transition_pct, 1 ),
                'passive_pct'      => round( $passive_pct, 1 ),
                'long_sentence_pct'=> round( $long_pct, 1 ),
                'max_paragraph'    => $max_paragraph,
                'issues'           => $issues,
                'score'            => round( $score, 2 ),
            );
        }

        public static function should_revise( $result ) {
            return is_array( $result ) && ! empty( $result['issues'] ) && ! empty( $result['words'] ) && $result['words'] >= 160 && ( ( isset( $result['sentences'] ) && $result['sentences'] >= 8 ) || $result['words'] >= 250 );
        }

        /** Reject revisions that would lose source links, direct quotations or structure. */
        public static function safe_revision( $original, $revised ) {
            $old = self::analyze( $original, '' );
            $new = self::analyze( $revised, '' );
            if ( empty( $old['words'] ) || $new['words'] < $old['words'] * 0.88 || $new['words'] > $old['words'] * 1.18 ) {
                return false;
            }
            if ( trim( (string) $revised ) === '' || strpos( (string) $revised, '```' ) !== false ) {
                return false;
            }
            preg_match_all( '~<a\b[^>]*\bhref\s*=\s*["\']([^"\']+)["\']~iu', (string) $original, $old_links );
            preg_match_all( '~<a\b[^>]*\bhref\s*=\s*["\']([^"\']+)["\']~iu', (string) $revised, $new_links );
            $old_urls = isset( $old_links[1] ) ? $old_links[1] : array();
            $new_urls = isset( $new_links[1] ) ? $new_links[1] : array();
            sort( $old_urls );
            sort( $new_urls );
            if ( $old_urls !== $new_urls ) {
                return false;
            }
            // Plain-text source URLs, quotations, percentages and numerical facts
            // deserve the same protection as linked sources and blockquotes.
            foreach ( array(
                '~https?://[^\s<\"\x{201C}\x{201D}]+~iu',
                '/[\x{201C}][^\x{201D}]+[\x{201D}]/u',
                '/[\x{2018}][^\x{2019}]+[\x{2019}]/u',
                '/"[^"\n]{8,}"/u',
                '/(?<![\p{L}\p{N}])\d+(?:[.,]\d+)*(?:\s?%)?(?![\p{L}\p{N}])/u',
            ) as $pattern ) {
                preg_match_all( $pattern, self::plain( $original ), $before_matches );
                preg_match_all( $pattern, self::plain( $revised ), $after_matches );
                $before_values = $before_matches[0];
                $after_values = $after_matches[0];
                sort( $before_values );
                sort( $after_values );
                if ( $before_values !== $after_values ) {
                    return false;
                }
            }
            foreach ( array( 'h2', 'h3', 'blockquote' ) as $tag ) {
                $pattern = '~<' . $tag . '\b[^>]*>(.*?)</' . $tag . '\s*>~isu';
                preg_match_all( $pattern, (string) $original, $a );
                preg_match_all( $pattern, (string) $revised, $b );
                $before = array_map( array( __CLASS__, 'plain' ), isset( $a[1] ) ? $a[1] : array() );
                $after  = array_map( array( __CLASS__, 'plain' ), isset( $b[1] ) ? $b[1] : array() );
                if ( $before !== $after ) {
                    return false;
                }
            }
            return true;
        }
    }
}
