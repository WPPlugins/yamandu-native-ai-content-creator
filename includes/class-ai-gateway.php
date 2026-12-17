<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! class_exists( 'YAMANDU_AI_Gateway' ) ) {

    final class YAMANDU_AI_Gateway {

        private $core;
        private $api_client;
        private $model_options_cache = array();

        public function __construct( $core ) {
            $this->core       = $core;
            $this->api_client = is_object( $core ) && method_exists( $core, 'api_client' ) ? $core->api_client() : null;
        }

        public function is_ai_client_available() {
            if ( ! function_exists( 'wp_ai_client_prompt' ) ) {
                return false;
            }

            if ( function_exists( 'wp_supports_ai' ) && ! wp_supports_ai() ) {
                return false;
            }

            return true;
        }

        public function is_connector_environment() {
            return $this->is_ai_client_available();
        }

        public function is_connector_mode() {
            if ( ! $this->is_ai_client_available() ) {
                return false;
            }

            return $this->is_text_available() || $this->is_image_generation_available();
        }

        public function get_mode() {
            return $this->is_connector_mode() ? 'connectors' : 'legacy';
        }

        public function is_text_available( $model_preference = '' ) {
            return $this->is_supported_for_capability( 'text', $model_preference );
        }

        public function is_image_generation_available( $model_preference = '' ) {
            return $this->is_supported_for_capability( 'image', $model_preference );
        }

        public function get_status() {
            $options = $this->options();

            return array(
                'mode'                 => $this->get_mode(),
                'ai_client_available'  => $this->is_ai_client_available() ? 1 : 0,
                'connector_environment'=> $this->is_connector_environment() ? 1 : 0,
                'text_available'       => $this->is_text_available() ? 1 : 0,
                'image_available'      => $this->is_image_generation_available() ? 1 : 0,
                'legacy_configured'    => ! empty( $options['api_key'] ) ? 1 : 0,
                'connectors_url'       => $this->connectors_admin_url(),
            );
        }

        public function connectors_admin_url() {
            return admin_url( 'options-connectors.php' );
        }

        public function get_model_options( $capability = 'text', $task = '' ) {
            $capability = $this->normalize_capability( $capability );
            $task       = sanitize_key( (string) $task );
            $items      = array(
                array(
                    'value'    => '',
                    'label'    => __( 'Automatic recommended', 'yamandu-native-ai-content-creator' ),
                    'provider' => '',
                ),
            );

            if ( ! $this->is_ai_client_available() ) {
                return $items;
            }

            foreach ( $this->get_connected_models_for_capability( $capability, $task ) as $candidate ) {
                if ( ! empty( $candidate['legacy'] ) ) {
                    continue;
                }
                $value = isset( $candidate['value'] ) ? $this->sanitize_model( (string) $candidate['value'] ) : '';
                if ( $value === '' ) {
                    continue;
                }

                $items[] = array(
                    'value'    => $value,
                    'label'    => isset( $candidate['label'] ) ? (string) $candidate['label'] : $value,
                    'provider' => isset( $candidate['provider'] ) ? (string) $candidate['provider'] : '',
                );
            }

            return $items;
        }

        public function generate_text( $prompt, $args = array() ) {
            $prompt = is_string( $prompt ) ? trim( $prompt ) : '';
            if ( $prompt === '' ) {
                return new WP_Error( 'yamandu_missing_prompt', __( 'Text prompt is missing.', 'yamandu-native-ai-content-creator' ) );
            }

            $consent = $this->assert_third_party_requests_enabled();
            if ( is_wp_error( $consent ) ) {
                return $consent;
            }

            if ( $this->is_connector_mode() ) {
                $result = $this->connector_generate_text( $prompt, $args );
                if ( ! is_wp_error( $result ) ) {
                    return $result;
                }

                $fallback = $this->legacy_fallback_after_connector_error( $result, $prompt, array(), $args, 'text' );
                if ( $fallback !== null ) {
                    return $fallback;
                }

                return $this->format_connector_error_for_user( $result );
            }

            return $this->legacy_generate_text( $prompt, $args );
        }

        public function generate_json( $prompt, $schema, $args = array() ) {
            $prompt = is_string( $prompt ) ? trim( $prompt ) : '';
            if ( $prompt === '' ) {
                return new WP_Error( 'yamandu_missing_prompt', __( 'Text prompt is missing.', 'yamandu-native-ai-content-creator' ) );
            }

            $schema = is_array( $schema ) ? $schema : array();
            if ( empty( $schema ) ) {
                return new WP_Error( 'yamandu_missing_schema', __( 'JSON schema is missing.', 'yamandu-native-ai-content-creator' ) );
            }

            $consent = $this->assert_third_party_requests_enabled();
            if ( is_wp_error( $consent ) ) {
                return $consent;
            }

            if ( $this->is_connector_mode() ) {
                $result = $this->connector_generate_json( $prompt, $schema, $args );
                if ( ! is_wp_error( $result ) ) {
                    return $result;
                }

                $fallback = $this->legacy_fallback_after_connector_error( $result, $prompt, $schema, $args, 'json' );
                if ( $fallback !== null ) {
                    return $fallback;
                }

                return $this->format_connector_error_for_user( $result );
            }

            return $this->legacy_generate_json( $prompt, $schema, $args );
        }

        public function generate_image( $prompt, $args = array() ) {
            $prompt = is_string( $prompt ) ? trim( wp_strip_all_tags( $prompt ) ) : '';
            if ( $prompt === '' ) {
                return new WP_Error( 'yamandu_missing_image_prompt', __( 'Image prompt is missing.', 'yamandu-native-ai-content-creator' ) );
            }

            $consent = $this->assert_third_party_requests_enabled();
            if ( is_wp_error( $consent ) ) {
                return $consent;
            }

            if ( $this->is_connector_mode() && ( $this->is_image_generation_available( $this->get_model_preference_value_from_args( $args, 'image' ) ) || $this->is_image_generation_available() ) ) {
                $result = $this->connector_generate_image( $prompt, $args );
                if ( ! is_wp_error( $result ) ) {
                    return $result;
                }

                $fallback = $this->legacy_fallback_after_connector_error( $result, $prompt, array(), $args, 'image' );
                if ( $fallback !== null ) {
                    return $fallback;
                }

                return $this->format_connector_error_for_user( $result );
            }

            return $this->legacy_generate_image( $prompt, $args );
        }

        private function connector_generate_text( $prompt, $args = array() ) {
            $manual_error = $this->manual_model_preference_error( $args, 'text' );
            if ( is_wp_error( $manual_error ) ) {
                return $manual_error;
            }

            $builder = $this->build_ai_prompt( $prompt, $args );
            if ( is_wp_error( $builder ) ) {
                return $builder;
            }

            try {
                $output = $this->generate_connector_text_checked( $builder, $args );
            } catch ( Throwable $e ) {
                return new WP_Error( 'yamandu_connector_text_error', $e->getMessage() );
            }

            if ( $this->is_missing_google_content_error( $output ) ) {
                // Some Google models spend a short cap on reasoning without
                // emitting visible text. Rebuild the prompt once with room.
                $retry_args = is_array( $args ) ? $args : array();
                $retry_args['max_tokens'] = min( 16384, max( 4096, absint( $retry_args['max_tokens'] ?? 0 ) ) );
                $retry_builder = $this->build_ai_prompt( $prompt, $retry_args );
                if ( ! is_wp_error( $retry_builder ) ) {
                    try {
                        $output = $this->generate_connector_text_checked( $retry_builder, $retry_args );
                    } catch ( Throwable $e ) {
                        $output = new WP_Error( 'yamandu_connector_text_error', $e->getMessage() );
                    }
                }
            }
            if ( is_wp_error( $output ) ) {
                return $output;
            }

            $text = $this->extract_text_from_ai_output( $output );
            if ( trim( $text ) === '' ) {
                return new WP_Error( 'yamandu_empty_text_response', __( 'The AI provider returned no text output.', 'yamandu-native-ai-content-creator' ) );
            }

            return $text;
        }

        private function connector_generate_json( $prompt, $schema, $args = array() ) {
            $args = is_array( $args ) ? $args : array();
            $task = isset( $args['task'] ) ? sanitize_key( (string) $args['task'] ) : '';

            if ( $task === 'image_metadata' ) {
                $attempts   = $this->text_generation_attempt_args( $args, 'image_metadata' );
                $last_error = null;

                foreach ( $attempts as $attempt_args ) {
                    $result = $this->connector_generate_json_once( $prompt, $schema, $attempt_args );
                    if ( ! is_wp_error( $result ) ) {
                        return $result;
                    }
                    $last_error = $result;
                    // Do not iterate through every connected model after a timeout,
                    // quota failure, authentication error or a non-recoverable error.
                    if ( ! $this->should_retry_text_generation_with_next_model( $result ) ) {
                        break;
                    }
                }

                if ( is_wp_error( $last_error ) ) {
                    return $last_error;
                }
            }

            // The Google connector may throw before it can decode an otherwise
            // successful HTTP response lacking candidates[0].content. Retry only
            // that structural failure (not auth, safety, quota or timeouts).
            // Honor fixed model selections; Automatic may try one other model.
            $attempts = $this->text_generation_attempt_args( $args, $task );
            $selected = $this->get_model_preference_value_from_args( $args, 'text' );
            if ( $selected === '' ) {
                // Prefer the AI Client's own automatic routing on the first pass.
                array_unshift( $attempts, $args );
            }
            $last_error = null;
            foreach ( array_slice( $attempts, 0, $selected !== '' ? 1 : 2 ) as $attempt_args ) {
                $result = $this->connector_generate_json_once( $prompt, $schema, $attempt_args );
                if ( ! $this->is_missing_google_content_error( $result ) ) {
                    return $result;
                }
                $last_error = $result;
                // Reasoning tokens can exhaust a small JSON budget with no
                // visible output; give short structured responses room to fit.
                $retry_args = $attempt_args;
                if ( isset( $args['allow_json_retry'] ) && ! $args['allow_json_retry'] ) {
                    return $result;
                }
                $retry_args['max_tokens'] = min( 32768, max( 8192, absint( $args['max_tokens'] ?? 0 ) * 2 ) );
                $retry_args['allow_json_retry'] = false;
                $result = $this->connector_generate_json_once( $prompt, $schema, $retry_args );
                if ( ! $this->is_missing_google_content_error( $result ) ) {
                    return $result;
                }
                $last_error = $result;
            }
            return is_wp_error( $last_error ) ? $last_error : new WP_Error(
                'yamandu_empty_text_response',
                __( 'The AI provider returned no usable content.', 'yamandu-native-ai-content-creator' )
            );
        }

        /** Only retry missing output structures; do not bypass safety or quota controls. */
        private function is_missing_google_content_error( $error ) {
            if ( ! is_wp_error( $error ) || $this->json_recovery_attempted( $error ) ) {
                return false;
            }
            if ( $this->is_connector_timeout_error( $error )
                || in_array( $this->error_status_code( $error ), array( 401, 403, 429, 500, 502, 503, 504 ), true ) ) {
                return false;
            }
            $message = strtolower( (string) $error->get_error_message() );
            return strpos( $message, 'candidates[0].content' ) !== false
                || strpos( $message, 'missing the candidates' ) !== false
                || in_array( (string) $error->get_error_code(), array( 'yamandu_empty_text_response', 'yamandu_image_result_empty', 'yamandu_no_generated_image' ), true );
        }

        private function connector_generate_json_once( $prompt, $schema, $args = array() ) {
            $args['structured_json'] = true;
            $manual_error = $this->manual_model_preference_error( $args, 'text' );
            if ( is_wp_error( $manual_error ) ) {
                return $manual_error;
            }

            try {
                $builder = $this->build_ai_prompt( $prompt, $args );
                if ( is_wp_error( $builder ) ) {
                    return $builder;
                }
                $builder = $builder->as_json_response( $this->normalize_json_schema( $schema ) );
                $output  = $this->generate_connector_text_checked( $builder, $args );
            } catch ( Throwable $e ) {
                $output = new WP_Error( 'yamandu_connector_json_error', $e->getMessage() );
            }

            $task = isset( $args['task'] ) ? sanitize_key( (string) $args['task'] ) : '';
            if ( ! is_wp_error( $output ) ) {
                $output = $this->decode_json_from_ai_output( $output, $task === 'image_metadata' ? array() : $schema );
                if ( ! is_wp_error( $output ) ) {
                    return $output;
                }
            }

            // A completed request may return malformed JSON despite the schema.
            // Try once without native structured-output mode, with the same
            // explicit model and a textual schema. Do not retry transport,
            // authentication, payment, safety or model-verification failures.
            if ( ! $this->is_recoverable_json_error( $output ) && ! $this->is_structured_mode_error( $output ) ) {
                return $output;
            }
            if ( isset( $args['allow_json_retry'] ) && ! $args['allow_json_retry'] ) {
                return $output;
            }
            $plain_prompt = rtrim( (string) $prompt ) . "\n\nReturn one complete valid JSON object matching this schema: " . wp_json_encode( $this->normalize_json_schema( $schema ) )
                . "\nJSON transport rules take precedence over article layout: put all HTML inside the JSON string values; escape double quotes, backslashes and line breaks as JSON requires. Use standalone HTML paragraphs for quotations, not raw line breaks in JSON strings. No markdown fences, commentary or trailing commas. Keep all required fields and finish the entire object. Shorten nonessential prose if needed.";
            $plain_args = $args;
            unset( $plain_args['response_schema'] );
            $plain_args['max_tokens'] = max( 4096, absint( $args['max_tokens'] ?? 0 ) );
            if ( $task !== 'image_metadata' ) {
                $plain_args['max_tokens'] = min( 32768, max( 8192, $plain_args['max_tokens'] * 2 ) );
            }
            if ( $task === 'image_metadata' ) {
                $plain_text = $this->connector_generate_text( $plain_prompt, $plain_args );
            } else {
                // Use a fresh builder; a structured response setting may persist
                // on the original builder. One request only, without nested retries.
                $plain_builder = $this->build_ai_prompt( $plain_prompt, $plain_args );
                if ( is_wp_error( $plain_builder ) ) {
                    return $plain_builder;
                }
                try {
                    $plain_text = $this->generate_connector_text_checked( $plain_builder, $plain_args );
                } catch ( Throwable $e ) {
                    $plain_text = new WP_Error( 'yamandu_connector_json_error', $e->getMessage() );
                }
            }
            $decoded = is_wp_error( $plain_text ) ? $plain_text : $this->decode_json_from_ai_output( $plain_text, $task === 'image_metadata' ? array() : $schema );
            if ( is_wp_error( $decoded ) ) {
                $data = $decoded->get_error_data();
                $data = is_array( $data ) ? $data : array( 'original_data' => $data );
                $data['yamandu_json_recovery_attempted'] = true;
                $decoded->add_data( $data );
            }
            return $decoded;
        }

        private function json_recovery_attempted( $error ) {
            $data = is_wp_error( $error ) ? $error->get_error_data() : null;
            return is_array( $data ) && ! empty( $data['yamandu_json_recovery_attempted'] );
        }

        private function is_recoverable_json_error( $error ) {
            return is_wp_error( $error ) && in_array( $error->get_error_code(), array( 'yamandu_invalid_json_response', 'yamandu_invalid_json_schema' ), true );
        }

        private function is_structured_mode_error( $error ) {
            if ( ! is_wp_error( $error ) || $this->is_connector_timeout_error( $error ) || $this->is_connector_authentication_error( $error ) ) {
                return false;
            }
            $status = $this->error_status_code( $error );
            if ( $status !== 0 && $status !== 400 && $status !== 422 ) {
                return false;
            }
            $message = strtolower( (string) $error->get_error_message() );
            return (bool) preg_match( '/response.?schema|response.?format|response.?mime.?type|structured output|json schema|as_json_response|asjsonresponse|valid json|json decode/', $message )
                && ! preg_match( '/safety|blocked|quota|billing|payment|credit|permission|authentication|rate limit/', $message );
        }

        private function text_generation_attempt_args( $args, $task = '' ) {
            $args = is_array( $args ) ? $args : array();
            $args['capability'] = 'text';
            if ( $task !== '' ) {
                $args['task'] = sanitize_key( (string) $task );
            }

            $selected = $this->get_model_preference_value_from_args( $args, 'text' );
            if ( $selected !== '' ) {
                $attempt = $args;
                $attempt['model_preference'] = array( $selected );
                return array( $attempt );
            }

            $attempts = array();
            $seen     = array();

            foreach ( $this->get_connected_models_for_capability( 'text', $task ) as $item ) {
                $value = isset( $item['value'] ) ? $this->sanitize_model( (string) $item['value'] ) : '';
                if ( $value === '' || isset( $seen[ $value ] ) ) {
                    continue;
                }
                $attempt = $args;
                $attempt['model_preference'] = array( $value );
                $attempts[] = $attempt;
                $seen[ $value ] = true;
            }

            if ( empty( $attempts ) ) {
                $attempts[] = $args;
            }

            return $attempts;
        }

        private function should_retry_text_generation_with_next_model( $error ) {
            if ( ! is_wp_error( $error ) ) {
                return false;
            }

            if ( $this->json_recovery_attempted( $error ) ) {
                return false;
            }
            $code = (string) $error->get_error_code();
            if ( in_array( $code, array( 'yamandu_empty_text_response', 'yamandu_invalid_json_response' ), true ) ) {
                return true;
            }

            $status = $this->error_status_code( $error );
            // 401/403 and 429 are not model-format errors; additional requests
            // can consume more quota without improving the outcome.
            if ( in_array( $status, array( 400, 404 ), true ) ) {
                return true;
            }

            $message = strtolower( (string) $error->get_error_message() );
            return strpos( $message, 'no text output' ) !== false || strpos( $message, 'valid json' ) !== false || strpos( $message, 'unsupported' ) !== false || strpos( $message, 'not support' ) !== false;
        }

        /** Decode a completed structured response without changing article text. */
        public function decode_json_from_ai_output( $output, $schema = array() ) {
            if ( is_wp_error( $output ) ) {
                return $output;
            }
            $schema_error = false;
            if ( is_array( $output ) || $output instanceof stdClass ) {
                $candidate = $this->validate_json_object( (array) $output, $schema );
                if ( $candidate !== null && ( ! empty( $schema ) || ! $this->is_response_envelope( (array) $output ) ) ) {
                    return $candidate;
                }
                $schema_error = true;
            }

            $text = trim( $this->extract_text_from_ai_output( $output instanceof stdClass ? (array) $output : $output ) );
            if ( substr( $text, 0, 3 ) === "\xEF\xBB\xBF" ) {
                $text = ltrim( substr( $text, 3 ) );
            }
            if ( $text === '' && ! $schema_error ) {
                return new WP_Error( 'yamandu_empty_text_response', __( 'The AI provider returned no text output.', 'yamandu-native-ai-content-creator' ) );
            }

            // Decode untouched JSON first. Repair literal control bytes in
            // strings and trailing structural commas only; never rewrite text.
            foreach ( array_unique( array( $text, $this->extract_first_json_object( $text ) ) ) as $json ) {
                if ( $json === '' ) {
                    continue;
                }
                $decoded = json_decode( $json, true );
                if ( in_array( json_last_error(), array( JSON_ERROR_CTRL_CHAR, JSON_ERROR_SYNTAX, JSON_ERROR_STATE_MISMATCH ), true ) ) {
                    $decoded = json_decode( $this->repair_json_serialization( $json ), true );
                }
                if ( json_last_error() !== JSON_ERROR_NONE || ! is_array( $decoded ) ) {
                    continue;
                }
                $candidate = $this->validate_json_object( $decoded, $schema );
                if ( $candidate !== null ) {
                    return $candidate;
                }
                $schema_error = true;
            }

            if ( $schema_error ) {
                return new WP_Error( 'yamandu_invalid_json_schema', __( 'The AI provider returned JSON without the required response fields.', 'yamandu-native-ai-content-creator' ) );
            }
            return new WP_Error( 'yamandu_invalid_json_response', __( 'The AI provider did not return valid JSON.', 'yamandu-native-ai-content-creator' ) );
        }

        private function is_response_envelope( $output ) {
            return isset( $output['candidates'] ) || isset( $output['choices'] ) || isset( $output['output'] ) || isset( $output['output_text'] ) || isset( $output['message'] ) || isset( $output['result'] ) || ( count( $output ) === 1 && ( isset( $output['text'] ) || isset( $output['content'] ) ) );
        }

        private function validate_json_object( $data, $schema ) {
            if ( count( $data ) === 1 && isset( $data[0] ) && is_array( $data[0] ) ) {
                $data = $data[0];
            }
            if ( empty( $data ) || ! $this->is_associative_array( $data ) ) {
                return null;
            }
            foreach ( (array) ( $schema['required'] ?? array() ) as $key ) {
                if ( ! array_key_exists( $key, $data ) ) {
                    return null;
                }
                $type = strtolower( (string) ( $schema['properties'][ $key ]['type'] ?? '' ) );
                if ( ( $type === 'string' && ! is_string( $data[ $key ] ) ) || ( $type === 'array' && ! is_array( $data[ $key ] ) ) || ( $type === 'integer' && ! is_int( $data[ $key ] ) ) ) {
                    return null;
                }
                if ( $key === 'content' && is_string( $data[ $key ] ) && trim( $data[ $key ] ) === '' ) {
                    return null;
                }
            }
            return $data;
        }

        private function repair_json_serialization( $json ) {
            $result = '';
            $in_string = false;
            $escaped = false;
            $length = strlen( $json );
            for ( $i = 0; $i < $length; $i++ ) {
                $char = $json[ $i ];
                if ( $in_string && ! $escaped && ord( $char ) < 32 ) {
                    $result .= sprintf( '\u%04x', ord( $char ) );
                    continue;
                }
                if ( ! $in_string && $char === ',' ) {
                    $next = $i + 1;
                    while ( $next < $length && strpos( " \t\r\n", $json[ $next ] ) !== false ) {
                        $next++;
                    }
                    if ( $next < $length && ( $json[ $next ] === '}' || $json[ $next ] === ']' ) ) {
                        continue;
                    }
                }
                $result .= $char;
                if ( $escaped ) {
                    $escaped = false;
                } elseif ( $in_string && $char === '\\' ) {
                    $escaped = true;
                } elseif ( $char === '"' ) {
                    $in_string = ! $in_string;
                }
            }
            return $result;
        }

        private function extract_text_from_ai_output( $output ) {
            if ( is_wp_error( $output ) ) {
                return '';
            }

            if ( is_string( $output ) ) {
                return $output;
            }

            if ( is_scalar( $output ) ) {
                return (string) $output;
            }

            if ( is_object( $output ) ) {
                if ( method_exists( $output, 'toMessage' ) ) {
                    try {
                        $message = $output->toMessage();
                        if ( is_object( $message ) && method_exists( $message, 'getParts' ) ) {
                            $text = '';
                            foreach ( $message->getParts() as $part ) {
                                if ( ! is_object( $part ) || ! method_exists( $part, 'getText' ) ) {
                                    continue;
                                }
                                if ( method_exists( $part, 'getChannel' ) ) {
                                    $channel = $part->getChannel();
                                    if ( is_object( $channel ) && is_callable( array( $channel, 'isContent' ) ) && ! $channel->isContent() ) {
                                        continue;
                                    }
                                }
                                $part_text = $part->getText();
                                if ( is_string( $part_text ) ) {
                                    $text .= $part_text;
                                }
                            }
                            return $text;
                        }
                    } catch ( Throwable $e ) {
                        // Older result objects can expose a different text accessor.
                    }
                }
                if ( method_exists( $output, 'toText' ) ) {
                    try {
                        $text = $output->toText();
                        if ( is_string( $text ) && trim( $text ) !== '' ) {
                            return $text;
                        }
                    } catch ( Throwable $e ) {
                        // Other result types may require a different accessor.
                    }
                }
                foreach ( array( 'getText', 'get_text', 'getOutputText', 'get_output_text', 'getContent', 'get_content', 'getMessage', 'get_message' ) as $method ) {
                    if ( method_exists( $output, $method ) ) {
                        try {
                            $value = $output->$method();
                        } catch ( Throwable $e ) {
                            $value = '';
                        }
                        $text = $this->extract_text_from_ai_output( $value );
                        if ( trim( $text ) !== '' ) {
                            return $text;
                        }
                    }
                }

                if ( $output instanceof JsonSerializable ) {
                    $text = $this->extract_text_from_ai_output( $output->jsonSerialize() );
                    if ( trim( $text ) !== '' ) {
                        return $text;
                    }
                }

                if ( method_exists( $output, 'toArray' ) ) {
                    try {
                        $text = $this->extract_text_from_ai_output( $output->toArray() );
                        if ( trim( $text ) !== '' ) {
                            return $text;
                        }
                    } catch ( Throwable $e ) {}
                }

                if ( method_exists( $output, '__toString' ) ) {
                    try {
                        return (string) $output;
                    } catch ( Throwable $e ) {
                        return '';
                    }
                }

                return '';
            }

            if ( is_array( $output ) ) {
                if ( ! $this->is_associative_array( $output ) ) {
                    $text = '';
                    foreach ( $output as $part ) {
                        $text .= $this->extract_text_from_ai_output( $part );
                    }
                    return $text;
                }
                if ( ! empty( $output['thought'] ) || ( isset( $output['channel'] ) && $output['channel'] !== 'content' ) || in_array( $output['type'] ?? '', array( 'thinking', 'reasoning', 'redacted_thinking' ), true ) ) {
                    return '';
                }
                if ( isset( $output['candidates'][0] ) ) {
                    $candidate = $output['candidates'][0];
                    return $this->extract_text_from_ai_output( $candidate['message'] ?? $candidate['content'] ?? array() );
                }
                if ( isset( $output['choices'][0]['message'] ) ) {
                    return $this->extract_text_from_ai_output( $output['choices'][0]['message'] );
                }
                foreach ( array( 'output_text', 'text', 'parts', 'content', 'message', 'result', 'output' ) as $key ) {
                    if ( isset( $output[ $key ] ) ) {
                        $text = $this->extract_text_from_ai_output( $output[ $key ] );
                        if ( trim( $text ) !== '' ) {
                            return $text;
                        }
                    }
                }
                return '';
            }

            return '';
        }

        private function extract_first_json_object( $text ) {
            $text = trim( (string) $text );
            if ( $text === '' ) {
                return '';
            }

            if ( preg_match( '/```(?:json)?\s*(\{.*?\})\s*```/is', $text, $m ) ) {
                return trim( (string) $m[1] );
            }

            $start = strpos( $text, '{' );
            if ( $start === false ) {
                return '';
            }

            $depth = 0;
            $in_string = false;
            $escape = false;
            $length = strlen( $text );
            for ( $i = $start; $i < $length; $i++ ) {
                $char = $text[ $i ];
                if ( $in_string ) {
                    if ( $escape ) {
                        $escape = false;
                    } elseif ( $char === '\\' ) {
                        $escape = true;
                    } elseif ( $char === '"' ) {
                        $in_string = false;
                    }
                    continue;
                }

                if ( $char === '"' ) {
                    $in_string = true;
                    continue;
                }

                if ( $char === '{' ) {
                    $depth++;
                } elseif ( $char === '}' ) {
                    $depth--;
                    if ( $depth === 0 ) {
                        return substr( $text, $start, $i - $start + 1 );
                    }
                }
            }

            return '';
        }

        private function is_associative_array( $array ) {
            return is_array( $array ) && array_keys( $array ) !== range( 0, count( $array ) - 1 );
        }

        private function connector_generate_image( $prompt, $args = array() ) {
            $manual_error = $this->manual_model_preference_error( $args, 'image' );
            if ( is_wp_error( $manual_error ) ) {
                return $manual_error;
            }

            $attempts = $this->image_generation_attempt_args( $args );
            $last_error = null;

            foreach ( array_slice( $attempts, 0, 3 ) as $attempt_args ) {
                $builder = $this->build_ai_prompt( $prompt, $attempt_args );
                if ( is_wp_error( $builder ) ) {
                    $last_error = $builder;
                    continue;
                }

                try {
                    $file = $this->generate_connector_image_checked( $builder, $attempt_args );
                } catch ( Throwable $e ) {
                    $file = new WP_Error( 'yamandu_connector_image_error', $e->getMessage() );
                }

                if ( ! is_wp_error( $file ) ) {
                    $file = $this->file_to_image_array( $file );
                    if ( ! is_wp_error( $file ) ) {
                        return $file;
                    }
                }

                $last_error = $file;
                if ( $this->is_missing_google_content_error( $file ) ) {
                    // One bounded retry for a missing image candidate, using
                    // the same requested model; never change a manual choice.
                    try {
                        $retry_file = $this->generate_connector_image_checked( $builder, $attempt_args );
                    } catch ( Throwable $e ) {
                        $retry_file = new WP_Error( 'yamandu_connector_image_error', $e->getMessage() );
                    }
                    if ( ! is_wp_error( $retry_file ) ) {
                        $retry_file = $this->file_to_image_array( $retry_file );
                        if ( ! is_wp_error( $retry_file ) ) {
                            return $retry_file;
                        }
                    }
                    $last_error = $retry_file;
                }
                if ( ! $this->should_retry_image_generation_with_next_model( $last_error ) ) {
                    break;
                }
            }

            if ( is_wp_error( $last_error ) ) {
                return $last_error;
            }

            return new WP_Error( 'yamandu_no_generated_image', __( 'The AI provider did not return an image.', 'yamandu-native-ai-content-creator' ) );
        }

        private function image_generation_attempt_args( $args ) {
            $args = is_array( $args ) ? $args : array();
            $args['task'] = 'image_generation';
            $args['capability'] = 'image';

            $selected = $this->get_model_preference_value_from_args( $args, 'image' );
            if ( $selected !== '' ) {
                $attempt = $args;
                $attempt['model_preference'] = array( $selected );
                return array( $attempt );
            }

            $attempts = array();
            $seen     = array();

            foreach ( $this->get_connected_models_for_capability( 'image', 'image_generation' ) as $item ) {
                $value = isset( $item['value'] ) ? $this->sanitize_model( (string) $item['value'] ) : '';
                if ( $value === '' || isset( $seen[ $value ] ) ) {
                    continue;
                }
                $attempt = $args;
                $attempt['model_preference'] = array( $value );
                $attempts[] = $attempt;
                $seen[ $value ] = true;
            }

            if ( empty( $attempts ) ) {
                $attempts[] = $args;
            }

            return $attempts;
        }

        private function should_retry_image_generation_with_next_model( $error ) {
            if ( ! is_wp_error( $error ) ) {
                return false;
            }

            $status = $this->error_status_code( $error );
            return in_array( $status, array( 400, 404 ), true )
                || $this->is_missing_google_content_error( $error );
        }

        private function error_status_code( $error ) {
            if ( ! is_wp_error( $error ) ) {
                return 0;
            }

            $data = $error->get_error_data();
            if ( is_array( $data ) && isset( $data['status'] ) ) {
                return absint( $data['status'] );
            }

            if ( is_object( $data ) && isset( $data->status ) ) {
                return absint( $data->status );
            }

            $message = (string) $error->get_error_message();
            if ( preg_match( '/\b(400|401|402|403|404|422|429|500|502|503|504)\b/', $message, $m ) ) {
                return absint( $m[1] );
            }

            return 0;
        }

        /** Verify the provider/model returned by WordPress for an explicit selection. */
        private function verify_result_model( $result, $args, $capability ) {
            $selected = $this->get_model_preference_value_from_args( $args, $capability );
            if ( $selected === '' || ! is_object( $result ) || ! method_exists( $result, 'getModelMetadata' ) ) {
                return true;
            }
            try {
                $metadata = $result->getModelMetadata();
                $actual = $this->metadata_value( $metadata, 'getId', 'id' );
                $actual = $this->sanitize_model( preg_replace( '#^models/#', '', $actual ) );
                $expected = $this->parse_model_value( $selected );
                if ( $actual !== '' && $actual !== $expected['model'] ) {
                    return new WP_Error( 'yamandu_model_mismatch', sprintf(
                        /* translators: 1: expected model ID, 2: actual model ID */
                        __( 'The connector used %2$s instead of the selected model %1$s. Check that the model is enabled for this provider.', 'yamandu-native-ai-content-creator' ),
                        $expected['model'], $actual
                    ) );
                }
                if ( $expected['provider'] !== '' && method_exists( $result, 'getProviderMetadata' ) ) {
                    $provider_meta = $result->getProviderMetadata();
                    $provider = $this->sanitize_model( $this->metadata_value( $provider_meta, 'getId', 'id' ) );
                    if ( $provider !== '' && $provider !== $expected['provider'] ) {
                        return new WP_Error( 'yamandu_provider_mismatch', __( 'The connector returned a different provider from the one selected.', 'yamandu-native-ai-content-creator' ) );
                    }
                }
            } catch ( Throwable $e ) {
                return new WP_Error( 'yamandu_model_verification_failed', $e->getMessage() );
            }
            return true;
        }

        private function generate_connector_text_checked( $builder, $args ) {
            $selected = $this->get_model_preference_value_from_args( $args, 'text' );
            if ( ( $selected !== '' || ! empty( $args['structured_json'] ) ) && is_callable( array( $builder, 'generate_text_result' ) ) ) {
                $result = $this->run_connector_request( $builder, 'generate_text_result', $args );
                if ( is_wp_error( $result ) ) {
                    return $result;
                }
                $verified = $this->verify_result_model( $result, $args, 'text' );
                if ( is_wp_error( $verified ) ) {
                    return $verified;
                }
                return $result;
            }
            return $this->run_connector_request( $builder, 'generate_text', $args );
        }

        private function generate_connector_image_checked( $builder, $args ) {
            $selected = $this->get_model_preference_value_from_args( $args, 'image' );
            if ( $selected !== '' && is_callable( array( $builder, 'generate_image_result' ) ) ) {
                $result = $this->run_connector_request( $builder, 'generate_image_result', $args );
                if ( is_wp_error( $result ) ) {
                    return $result;
                }
                $verified = $this->verify_result_model( $result, $args, 'image' );
                if ( is_wp_error( $verified ) ) {
                    return $verified;
                }
                if ( is_object( $result ) && method_exists( $result, 'toImageFile' ) ) {
                    try {
                        return $result->toImageFile();
                    } catch ( Throwable $e ) {
                        // Some providers include multiple file parts. Inspect the content parts below.
                    }
                }
                if ( is_object( $result ) && method_exists( $result, 'toMessage' ) ) {
                    $message = $result->toMessage();
                    if ( is_object( $message ) && method_exists( $message, 'getParts' ) ) {
                        foreach ( $message->getParts() as $part ) {
                            if ( ! is_object( $part ) || ! method_exists( $part, 'getFile' ) ) {
                                continue;
                            }
                            if ( method_exists( $part, 'getChannel' ) ) {
                                $channel = $part->getChannel();
                                if ( is_object( $channel ) && is_callable( array( $channel, 'isContent' ) ) && ! $channel->isContent() ) {
                                    continue;
                                }
                            }
                            $file = $part->getFile();
                            if ( is_object( $file ) && ( ! method_exists( $file, 'isImage' ) || $file->isImage() ) ) {
                                return $file;
                            }
                        }
                    }
                }
                return new WP_Error( 'yamandu_image_result_empty', __( 'The selected model generated no usable image.', 'yamandu-native-ai-content-creator' ) );
            }
            return $this->run_connector_request( $builder, 'generate_image', $args );
        }

        private function build_ai_prompt( $prompt, $args = array() ) {
            if ( ! $this->is_ai_client_available() ) {
                return new WP_Error( 'yamandu_ai_client_unavailable', __( 'WordPress AI Client is not available.', 'yamandu-native-ai-content-creator' ) );
            }

            $args       = is_array( $args ) ? $args : array();
            $builder    = wp_ai_client_prompt( $prompt );
            $preference = $this->get_model_preference_from_args( $args, isset( $args['capability'] ) ? $args['capability'] : 'text' );

            // The WordPress AI Client defaults to a 30-second transport timeout.
            // Apply the timeout requested by Yamandu for each operation without
            // raising timeout limits globally for every plugin on the site.
            $builder = $this->with_connector_timeout( $builder, $args );

            $temperature = array_key_exists( 'temperature', $args ) ? (float) $args['temperature'] : null;
            if ( $temperature !== null && ! $this->preference_uses_claude_5( $preference ) && ! $this->preference_uses_gemini_3_plus( $preference ) && ! $this->preference_uses_gpt_6( $preference ) ) {
                $builder = $builder->using_temperature( $temperature );
            }

            $max_tokens = array_key_exists( 'max_tokens', $args ) ? absint( $args['max_tokens'] ) : 0;
            if ( $max_tokens > 0 ) {
                $builder = $builder->using_max_tokens( $max_tokens );
            }

            $system_instruction = isset( $args['system_instruction'] ) ? trim( (string) $args['system_instruction'] ) : '';
            if ( $system_instruction !== '' ) {
                $builder = $builder->using_system_instruction( $system_instruction );
            }

            if ( ! empty( $preference['provider'] ) ) {
                try {
                    $builder = $builder->using_provider( $preference['provider'] );
                } catch ( Throwable $e ) {
                    return new WP_Error( 'yamandu_provider_selection_failed', $e->getMessage() );
                }
            }

            if ( ! empty( $preference['models'] ) ) {
                try {
                    $builder = call_user_func_array( array( $builder, 'using_model_preference' ), $preference['models'] );
                } catch ( Throwable $e ) {
                    return new WP_Error( 'yamandu_model_selection_failed', $e->getMessage() );
                }
            }

            $file_path = isset( $args['file_path'] ) ? (string) $args['file_path'] : '';
            $mime_type = isset( $args['mime_type'] ) ? (string) $args['mime_type'] : '';

            if ( $file_path !== '' && file_exists( $file_path ) && is_readable( $file_path ) ) {
                if ( $mime_type === '' ) {
                    $ft = wp_check_filetype( $file_path );
                    $mime_type = ! empty( $ft['type'] ) ? (string) $ft['type'] : 'image/jpeg';
                }
                try {
                    $builder = $builder->with_file( $file_path, $mime_type );
                } catch ( Throwable $e ) {}
            }

            return $builder;
        }

        /**
         * Normalize individual AI request timeouts, leaving site-level timeout
         * decisions to the hosting platform. No arbitrary timeout of zero.
         */
        private function connector_request_timeout( $args ) {
            $args = is_array( $args ) ? $args : array();
            $capability = isset( $args['capability'] ) ? (string) $args['capability'] : 'text';
            $default = $capability === 'image' ? 150 : 120;
            $value = isset( $args['timeout'] ) ? (int) $args['timeout'] : $default;
            if ( $value <= 0 ) {
                $value = $default;
            }
            return max( 30, min( 240, $value ) );
        }

        /**
         * Use the official AI Client request options rather than a site-wide
         * timeout filter. Earlier client versions are covered by the scoped
         * WordPress HTTP filter in run_connector_request().
         */
        private function with_connector_timeout( $builder, $args ) {
            $dto_class = 'WordPress\\AiClient\\Providers\\Http\\DTO\\RequestOptions';
            if ( ! class_exists( $dto_class ) || ! is_callable( array( $builder, 'using_request_options' ) ) ) {
                return $builder;
            }
            try {
                $options = $dto_class::fromArray( array( 'timeout' => (float) $this->connector_request_timeout( $args ) ) );
                $builder = $builder->using_request_options( $options );
            } catch ( Throwable $e ) {
                // Do not prevent a working provider from generating content.
                // The per-request HTTP safeguard below remains available.
            }
            return $builder;
        }

        /**
         * Scoped safeguard for WordPress AI Client implementations that still
         * supply the default 30s timeout to the HTTP API. It is installed only
         * for the duration of one Yamandu request and only adjusts the
         * recognized provider-generation endpoints; unrelated calls remain
         * unchanged, including Google model discovery and unrelated plugins.
         */
        private function run_connector_request( $builder, $method, $args ) {
            $timeout = $this->connector_request_timeout( $args );
            $is_text_request = ( $args['capability'] ?? 'text' ) !== 'image';
            $api_client = $this->api_client;
            $filter = static function ( $http_args, $url ) use ( $timeout, $is_text_request, $api_client ) {
                $parts = function_exists( 'wp_parse_url' ) ? wp_parse_url( $url ) : parse_url( $url );
                if ( ! is_array( $parts ) || ! isset( $parts['host'], $parts['path'] ) ) {
                    return $http_args;
                }
                $host = strtolower( $parts['host'] );
                $path = (string) $parts['path'];
                $is_gemini = $host === 'generativelanguage.googleapis.com' && strpos( $path, ':generateContent' ) !== false;
                $is_openai = $host === 'api.openai.com' && (bool) preg_match( '#^/v1/(responses|chat/completions|images/(generations|edits))$#', $path );
                $is_anthropic = $host === 'api.anthropic.com' && $path === '/v1/messages';
                if ( ! $is_gemini && ! $is_openai && ! $is_anthropic ) {
                    return $http_args;
                }
                if ( ! is_array( $http_args ) ) {
                    return $http_args;
                }
                $http_args['timeout'] = max( $timeout, isset( $http_args['timeout'] ) ? (float) $http_args['timeout'] : 0 );
                if ( $is_gemini && $is_text_request && preg_match( '~/(?:gemini-4-neon|gemini-4-hydrogen):generateContent$~i', rawurldecode( $path ) ) && is_object( $api_client ) && method_exists( $api_client, 'normalize_gemini_payload' ) && isset( $http_args['body'] ) && is_string( $http_args['body'] ) ) {
                    $payload = json_decode( $http_args['body'], true );
                    if ( is_array( $payload ) ) {
                        $normalized = $api_client->normalize_gemini_payload( $path, $payload );
                        if ( $normalized !== $payload ) {
                            $encoded = wp_json_encode( $normalized, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
                            if ( is_string( $encoded ) ) {
                                $http_args['body'] = $encoded;
                            }
                        }
                    }
                }
                return $http_args;
            };
            $has_hooks = function_exists( 'add_filter' ) && function_exists( 'remove_filter' );
            if ( $has_hooks ) {
                add_filter( 'http_request_args', $filter, 1000, 2 );
            }
            try {
                return $builder->$method();
            } finally {
                if ( $has_hooks ) {
                    remove_filter( 'http_request_args', $filter, 1000 );
                }
            }
        }

        /**
         * Gemini 3 and newer require their own default sampling configuration.
         * For automatic model selection, omit custom temperature because the
         * WordPress connector may select Gemini after the prompt is built.
         */
        private function preference_uses_gemini_3_plus( $preference ) {
            $preference = is_array( $preference ) ? $preference : array();
            $models     = isset( $preference['models'] ) && is_array( $preference['models'] ) ? $preference['models'] : array();
            if ( empty( $models ) ) {
                return true;
            }
            foreach ( $models as $model ) {
                if ( preg_match( '/^gemini-([3-9]|[1-9][0-9])(?:\.|-)/i', (string) $model ) ) {
                    return true;
                }
            }
            return false;
        }

        private function preference_uses_gpt_6( $preference ) {
            $models = isset( $preference['models'] ) ? (array) $preference['models'] : array();
            foreach ( $models as $model ) {
                if ( preg_match( '/^gpt-6(?:[.-]|$)/i', (string) $model ) ) {
                    return true;
                }
            }
            return false;
        }

        private function preference_uses_claude_5( $preference ) {
            $preference = is_array( $preference ) ? $preference : array();
            $provider   = isset( $preference['provider'] ) ? strtolower( (string) $preference['provider'] ) : '';
            $models     = isset( $preference['models'] ) && is_array( $preference['models'] ) ? $preference['models'] : array();

            if ( strpos( $provider, 'anthropic' ) !== false || strpos( $provider, 'claude' ) !== false ) {
                return true;
            }

            foreach ( $models as $model ) {
                $model = strtolower( (string) $model );
                if ( strpos( $model, 'claude-fable-5' ) === 0 || strpos( $model, 'claude-opus-5' ) === 0 || strpos( $model, 'claude-sonnet-5' ) === 0 || strpos( $model, 'claude-haiku-5' ) === 0 ) {
                    return true;
                }
            }

            return false;
        }

        private function is_supported_for_capability( $capability, $model_preference = '' ) {
            if ( ! $this->is_ai_client_available() ) {
                return false;
            }

            $capability = $this->normalize_capability( $capability );
            $model_preference = $this->sanitize_model( (string) $model_preference );

            if ( $model_preference !== '' ) {
                return $this->model_value_is_connected( $capability, $model_preference, '' );
            }

            $models = $this->get_connected_models_for_capability( $capability, '' );
            if ( ! empty( $models ) ) {
                return true;
            }

            $builder = $this->build_ai_prompt( 'test', array( 'capability' => $capability ) );
            if ( is_wp_error( $builder ) ) {
                return false;
            }

            try {
                if ( $capability === 'image' ) {
                    return (bool) $builder->is_supported_for_image_generation();
                }

                return (bool) $builder->is_supported_for_text_generation();
            } catch ( Throwable $e ) {
                return false;
            }
        }

        private function get_model_preference_value_from_args( $args, $capability = 'text' ) {
            $args = is_array( $args ) ? $args : array();

            if ( ! empty( $args['model_preference'] ) ) {
                $raw = is_array( $args['model_preference'] ) ? reset( $args['model_preference'] ) : $args['model_preference'];
                $raw = $this->sanitize_model( (string) $raw );
                if ( $raw !== '' ) {
                    return $raw;
                }
            }

            $option_key = $this->preference_option_key( $capability, isset( $args['task'] ) ? $args['task'] : '' );
            $model      = $this->sanitize_model( (string) $this->get_option_value( $option_key, '' ) );

            return $model;
        }

        private function get_model_preference_from_args( $args, $capability = 'text' ) {
            $args       = is_array( $args ) ? $args : array();
            $capability = $this->normalize_capability( $capability );
            $task       = isset( $args['task'] ) ? sanitize_key( (string) $args['task'] ) : '';
            $preference = array(
                'provider' => '',
                'models'   => array(),
            );

            $raw_models = array();
            if ( ! empty( $args['model_preference'] ) ) {
                $raw_models = is_array( $args['model_preference'] ) ? $args['model_preference'] : array( $args['model_preference'] );
            }

            if ( empty( $raw_models ) ) {
                $option_key = $this->preference_option_key( $capability, $task );
                $model      = $this->sanitize_model( (string) $this->get_option_value( $option_key, '' ) );
                if ( $model !== '' ) {
                    $raw_models[] = $model;
                }
            }

            foreach ( $raw_models as $model ) {
                $model = $this->sanitize_model( (string) $model );
                if ( $model === '' ) {
                    continue;
                }

                $parsed = $this->parse_model_value( $model );
                if ( ! $this->model_value_is_connected( $capability, $model, $task ) ) {
                    continue;
                }

                if ( $parsed['provider'] !== '' && $preference['provider'] === '' ) {
                    $preference['provider'] = $parsed['provider'];
                }

                if ( $parsed['model'] !== '' ) {
                    $preference['models'][] = $parsed['model'];
                }
            }

            // No selection means the WordPress AI Client makes the choice.
            // Do not inadvertently turn "Automatic" into a fixed cross-provider list.

            $preference['models'] = array_values( array_unique( $preference['models'] ) );

            return $preference;
        }

        private function preference_option_key( $capability, $task = '' ) {
            $capability = $this->normalize_capability( $capability );
            $task       = sanitize_key( (string) $task );

            if ( $capability === 'image' || $task === 'image_generation' ) {
                return 'yamandu_image_generation_model_preference';
            }

            if ( $task === 'title' ) {
                return 'yamandu_title_model_preference';
            }

            if ( $task === 'excerpt' ) {
                return 'yamandu_excerpt_model_preference';
            }

            if ( $task === 'image_metadata' ) {
                return 'yamandu_image_metadata_model_preference';
            }

            return 'yamandu_text_model_preference';
        }

        private function get_connected_models_for_capability( $capability, $task = '' ) {
            $capability = $this->normalize_capability( $capability );
            $task       = sanitize_key( (string) $task );
            $cache_key  = $capability . ':' . $task;
            if ( isset( $this->model_options_cache[ $cache_key ] ) ) {
                return $this->model_options_cache[ $cache_key ];
            }

            $models = $this->discover_connected_models_for_capability( $capability, $task );
            $this->model_options_cache[ $cache_key ] = $models;

            return $models;
        }

        private function discover_connected_models_for_capability( $capability, $task = '' ) {
            if ( ! $this->is_ai_client_available() ) {
                return array();
            }

            if ( ! class_exists( '\WordPress\AiClient\AiClient' ) || ! class_exists( '\WordPress\AiClient\Providers\Models\DTO\ModelRequirements' ) ) {
                return array();
            }

            try {
                $registry = \WordPress\AiClient\AiClient::defaultRegistry();
            } catch ( Throwable $e ) {
                return array();
            }

            if ( ! is_object( $registry ) || ! method_exists( $registry, 'findModelsMetadataForSupport' ) ) {
                return array();
            }

            $capability_enum = $this->capability_enum( $capability );
            if ( $capability_enum === null ) {
                return array();
            }

            try {
                $requirements = new \WordPress\AiClient\Providers\Models\DTO\ModelRequirements( array( $capability_enum ), array() );
            } catch ( ArgumentCountError $e ) {
                try {
                    $requirements = new \WordPress\AiClient\Providers\Models\DTO\ModelRequirements( array( $capability_enum ) );
                } catch ( Throwable $inner ) {
                    return array();
                }
            } catch ( Throwable $e ) {
                return array();
            }

            try {
                $provider_models = $registry->findModelsMetadataForSupport( $requirements );
            } catch ( Throwable $e ) {
                return array();
            }

            if ( ! is_array( $provider_models ) ) {
                return array();
            }

            $items = array();
            foreach ( $provider_models as $provider_model ) {
                if ( ! is_object( $provider_model ) || ! method_exists( $provider_model, 'getProvider' ) || ! method_exists( $provider_model, 'getModels' ) ) {
                    continue;
                }

                $provider      = $provider_model->getProvider();
                $provider_id   = $this->sanitize_model( $this->metadata_value( $provider, 'getId', 'id' ) );
                $provider_name = $this->metadata_value( $provider, 'getName', 'name' );

                if ( $provider_id === '' ) {
                    continue;
                }

                if ( $provider_name === '' ) {
                    $provider_name = ucfirst( $provider_id );
                }

                $models = $provider_model->getModels();
                if ( ! is_array( $models ) ) {
                    continue;
                }

                foreach ( $models as $model ) {
                    $raw_model_id = (string) $this->metadata_value( $model, 'getId', 'id' );
                    // Ignore redirected IDs rather than marking their replacement as verified.
                    $raw_model_id = preg_replace( '#^models/#', '', $raw_model_id );
                    if ( YAMANDU_Utils::normalize_model_alias( $raw_model_id ) !== $raw_model_id ) {
                        continue;
                    }
                    $legacy = $this->is_deprecated_registry_model( $provider_id, $provider_name, $raw_model_id );
                    $model_id = $this->sanitize_model( $raw_model_id );
                    if ( $model_id === '' ) {
                        continue;
                    }

                    $rank = $this->curated_model_rank( $provider_id, $provider_name, $model_id, $capability, $task );
                    if ( $rank === false ) {
                        // The registry already confirmed this model's capability. Do not
                        // hide new or third-party models just because Yamandu doesn't know them.
                        if ( ! $this->model_is_suitable_for_capability( $model_id, $capability ) ) {
                            continue;
                        }
                        $rank = 500;
                    }

                    $model_name = $this->metadata_value( $model, 'getName', 'name' );
                    if ( $model_name === '' ) {
                        $model_name = $this->friendly_model_label( $model_id );
                    }

                    $items[] = array(
                        'value'       => $provider_id . ':' . $model_id,
                        'model_id'    => $model_id,
                        'provider_id' => $provider_id,
                        'provider'    => $this->friendly_provider_label( $provider_id, $provider_name ),
                        'label'       => $model_name,
                        'rank'        => (int) $rank,
                        'verified'    => true,
                        'legacy'      => $legacy,
                    );
                }

                foreach ( $this->curated_models_for_provider( $provider_id, $provider_name, $capability, $task ) as $curated ) {
                    $model_id = isset( $curated['model_id'] ) ? $this->sanitize_model( (string) $curated['model_id'] ) : '';
                    if ( $model_id === '' ) {
                        continue;
                    }

                    $rank = isset( $curated['rank'] ) ? (int) $curated['rank'] : $this->curated_model_rank( $provider_id, $provider_name, $model_id, $capability, $task );
                    if ( $rank === false ) {
                        continue;
                    }

                    $items[] = array(
                        'value'       => $provider_id . ':' . $model_id,
                        'model_id'    => $model_id,
                        'provider_id' => $provider_id,
                        'provider'    => $this->friendly_provider_label( $provider_id, $provider_name ),
                        'label'       => ( isset( $curated['label'] ) ? (string) $curated['label'] : $this->friendly_model_label( $model_id ) ) . ' — ' . __( 'check connector availability', 'yamandu-native-ai-content-creator' ),
                        'verified'    => false,
                        'rank'        => $rank,
                    );
                }
            }

            $items = $this->dedupe_model_items( (array) apply_filters( 'yamandu_connected_model_options', $items, $capability, $task, $this ) );
            $items = $this->sort_curated_model_items( $items );

            return $items;
        }

        /** Officially documented IDs; listed only for installed, connected providers. */
        private function curated_models_for_provider( $provider_id, $provider_name, $capability, $task ) {
            $family = $this->provider_family( $provider_id, $provider_name );
            $image = $this->normalize_capability( $capability ) === 'image' || sanitize_key( (string) $task ) === 'image_generation';
            $ids = array();
            if ( $family === 'google' ) {
                $ids = $image ? array(
                    'gemini-nano-banana-3', 'gemini-nano-banana-2.1', 'gemini-3-pro-image',
                    'gemini-3.1-flash-image', 'gemini-3.1-flash-lite-image', 'gemini-2.5-flash-image',
                ) : array(
                    'gemini-4-neon', 'gemini-4-carbon', 'gemini-4-hydrogen', 'gemini-3.8-flash',
                    'gemini-3.6-flash', 'gemini-3.5-flash-lite', 'gemini-3.1-flash-lite',
                    'gemini-3.1-pro-preview', 'gemini-3-flash-preview',
                );
            } elseif ( $family === 'openai' ) {
                $ids = $image ? array(
                    'gpt-image-2.6-sunburst', 'gpt-image-2.6-flare', 'gpt-image-2.5-sunburst', 'gpt-image-2.5-flare', 'gpt-image-2',
                ) : array(
                    'gpt-6.2-sol', 'gpt-6.1-terra', 'gpt-6.2-astra', 'gpt-6-luna',
                );
            } elseif ( $family === 'anthropic' && ! $image ) {
                $ids = array( 'claude-sonnet-5-5', 'claude-opus-5-5', 'claude-haiku-5-5', 'claude-fable-5-2' );
            }
            $result = array();
            foreach ( $ids as $index => $id ) {
                $result[] = array( 'model_id' => $id, 'label' => $this->friendly_model_label( $id ), 'rank' => $index + 1 );
            }
            return $result;
        }

        private function is_deprecated_registry_model( $provider_id, $provider_name, $model_id ) {
            $family = $this->provider_family( $provider_id, $provider_name );
            if ( $family === 'google' ) {
                return YAMANDU_Utils::is_legacy_google_model( $model_id );
            }
            if ( $family === 'openai' ) {
                return in_array( $model_id, array( 'gpt-4.1', 'gpt-4.1-mini', 'gpt-4.1-nano', 'gpt-4o', 'gpt-4o-mini', 'gpt-5', 'gpt-5-mini', 'gpt-5-nano', 'gpt-5-pro', 'gpt-5.1', 'gpt-5.4-nano', 'gpt-3.5-turbo', 'gpt-4', 'gpt-4-turbo', 'dall-e-2', 'dall-e-3' ), true );
            }
            return false;
        }

        private function provider_family( $provider_id, $provider_name ) {
            $haystack = strtolower( (string) $provider_id . ' ' . (string) $provider_name );
            if ( strpos( $haystack, 'openai' ) !== false || strpos( $haystack, 'open-ai' ) !== false ) {
                return 'openai';
            }
            if ( strpos( $haystack, 'google' ) !== false || strpos( $haystack, 'gemini' ) !== false ) {
                return 'google';
            }
            if ( strpos( $haystack, 'anthropic' ) !== false || strpos( $haystack, 'claude' ) !== false ) {
                return 'anthropic';
            }
            return '';
        }

        private function curated_model_rank( $provider_id, $provider_name, $model_id, $capability, $task ) {
            $model = strtolower( (string) $model_id );
            if ( ! $this->model_is_suitable_for_capability( $model, $capability ) ) {
                return false;
            }
            foreach ( $this->curated_models_for_provider( $provider_id, $provider_name, $capability, $task ) as $entry ) {
                if ( $entry['model_id'] === $model ) {
                    return (int) $entry['rank'];
                }
            }
            return 500; // New model in connector metadata, not yet in Yamandu's reference list.
        }

        private function model_is_suitable_for_capability( $model, $capability ) {
            $model = strtolower( (string) $model );
            if ( $model === '' ) {
                return false;
            }
            if ( $this->normalize_capability( $capability ) === 'image' ) {
                // The provider's image capability metadata is authoritative: future
                // image brands may not have "image" in their model IDs.
                return true;
            }
            return ! preg_match( '/(?:embedding|embed|tts|speech|audio|realtime|transcrib|moderation|^imagen-|image-|banana|live|video|computer-use|deep-research|robotics|omni)/', $model );
        }

        private function sort_curated_model_items( $items ) {
            usort(
                $items,
                function ( $a, $b ) {
                    $ap = isset( $a['provider_id'] ) ? (string) $a['provider_id'] : '';
                    $bp = isset( $b['provider_id'] ) ? (string) $b['provider_id'] : '';
                    $ar = isset( $a['rank'] ) ? (int) $a['rank'] : 999;
                    $br = isset( $b['rank'] ) ? (int) $b['rank'] : 999;
                    if ( $ar === $br ) {
                        return strcmp( $ap . ( isset( $a['model_id'] ) ? (string) $a['model_id'] : '' ), $bp . ( isset( $b['model_id'] ) ? (string) $b['model_id'] : '' ) );
                    }
                    return $ar < $br ? -1 : 1;
                }
            );

            return $items;
        }

        private function friendly_provider_label( $provider_id, $provider_name ) {
            $family = $this->provider_family( $provider_id, $provider_name );
            if ( $family === 'openai' ) {
                return 'OpenAI';
            }
            if ( $family === 'google' ) {
                return 'Google';
            }
            if ( $family === 'anthropic' ) {
                return 'Anthropic';
            }
            return $provider_name !== '' ? $provider_name : ucfirst( (string) $provider_id );
        }

        private function friendly_model_label( $model_id ) {
            $label = str_replace( array( '-', '_' ), ' ', (string) $model_id );
            $label = preg_replace( '/\s+/', ' ', $label );
            return ucwords( trim( $label ) );
        }

        private function capability_enum( $capability ) {
            $class = '\WordPress\AiClient\Providers\Models\Enums\CapabilityEnum';
            if ( ! class_exists( $class ) ) {
                return null;
            }

            $method = $this->normalize_capability( $capability ) === 'image' ? 'imageGeneration' : 'textGeneration';
            if ( is_callable( array( $class, $method ) ) ) {
                return call_user_func( array( $class, $method ) );
            }

            $constant = $this->normalize_capability( $capability ) === 'image' ? 'IMAGE_GENERATION' : 'TEXT_GENERATION';
            if ( defined( $class . '::' . $constant ) ) {
                $value = constant( $class . '::' . $constant );
                if ( is_callable( array( $class, 'from' ) ) ) {
                    return call_user_func( array( $class, 'from' ), $value );
                }
                return $value;
            }

            return null;
        }

        private function metadata_value( $object, $method, $array_key ) {
            if ( is_object( $object ) && method_exists( $object, $method ) ) {
                $value = $object->$method();
                return is_scalar( $value ) ? (string) $value : '';
            }

            if ( is_object( $object ) && method_exists( $object, 'toArray' ) ) {
                $array = $object->toArray();
                if ( is_array( $array ) && isset( $array[ $array_key ] ) && is_scalar( $array[ $array_key ] ) ) {
                    return (string) $array[ $array_key ];
                }
            }

            return '';
        }

        private function dedupe_model_items( $items ) {
            $seen = array();
            $out = array();

            foreach ( $items as $item ) {
                if ( ! is_array( $item ) || empty( $item['value'] ) ) {
                    continue;
                }

                $value = $this->sanitize_model( (string) $item['value'] );
                if ( $value === '' ) {
                    continue;
                }
                if ( isset( $seen[ $value ] ) ) {
                    $existing = $seen[ $value ];
                    if ( ! empty( $item['verified'] ) && empty( $out[ $existing ]['verified'] ) ) {
                        $out[ $existing ] = $item;
                    }
                    continue;
                }
                $seen[ $value ] = count( $out );
                $item['value'] = $value;
                $out[] = $item;
            }

            return $out;
        }

        private function model_value_is_connected( $capability, $value, $task = '' ) {
            $value = $this->sanitize_model( (string) $value );
            if ( $value === '' ) {
                return false;
            }

            $parsed = $this->parse_model_value( $value );
            foreach ( $this->get_connected_models_for_capability( $capability, $task ) as $model ) {
                $candidate_value = isset( $model['value'] ) ? $this->sanitize_model( (string) $model['value'] ) : '';
                $candidate_model = isset( $model['model_id'] ) ? $this->sanitize_model( (string) $model['model_id'] ) : '';
                $candidate_provider = isset( $model['provider_id'] ) ? $this->sanitize_model( (string) $model['provider_id'] ) : '';

                if ( $candidate_value !== '' && $candidate_value === $value ) {
                    return true;
                }

                if ( $parsed['provider'] === '' && $candidate_model !== '' && $candidate_model === $parsed['model'] ) {
                    return true;
                }

                if ( $parsed['provider'] !== '' && $candidate_model === $parsed['model'] && $candidate_provider === $parsed['provider'] ) {
                    return true;
                }
            }

            return false;
        }

        private function parse_model_value( $value ) {
            $value = $this->sanitize_model( (string) $value );
            $provider = '';
            $model = $value;

            if ( strpos( $value, ':' ) !== false ) {
                $parts = explode( ':', $value, 2 );
                $provider = $this->sanitize_model( $parts[0] );
                $model = $this->sanitize_model( $parts[1] );
            }

            return array(
                'provider' => $provider,
                'model'    => $model,
            );
        }

        private function file_to_image_array( $file ) {
            $data_uri = '';
            if ( is_object( $file ) && method_exists( $file, 'getDataUri' ) ) {
                $data_uri = (string) $file->getDataUri();
            } elseif ( is_object( $file ) && method_exists( $file, 'get_data_uri' ) ) {
                $data_uri = (string) $file->get_data_uri();
            } elseif ( is_string( $file ) ) {
                $data_uri = $file;
            }

            if ( $data_uri === '' ) {
                return new WP_Error( 'yamandu_no_generated_image', __( 'The AI provider did not return an image.', 'yamandu-native-ai-content-creator' ) );
            }

            $mime = 'image/png';
            $data = $data_uri;

            if ( preg_match( '#^data:([^;]+);base64,(.+)$#', $data_uri, $m ) ) {
                $mime = (string) $m[1];
                $data = (string) $m[2];
            }

            return array(
                'data'      => $data,
                'mime_type' => $mime,
            );
        }

        private function manual_model_preference_error( $args, $capability = 'text' ) {
            $args       = is_array( $args ) ? $args : array();
            $capability = $this->normalize_capability( $capability );
            $selected   = $this->get_model_preference_value_from_args( $args, $capability );

            if ( $selected === '' ) {
                return null;
            }

            $task = isset( $args['task'] ) ? sanitize_key( (string) $args['task'] ) : '';
            if ( ! $this->model_value_is_connected( $capability, $selected, $task ) ) {
                return new WP_Error(
                    'yamandu_selected_connector_model_unavailable',
                    __( 'The selected AI model is not currently available from the connected provider. Choose Automatic recommended, reconnect the provider in WordPress Connectors, or configure the legacy Gemini API integration in Yamandu settings.', 'yamandu-native-ai-content-creator' ),
                    array( 'selected_model' => $selected )
                );
            }

            return null;
        }

        private function format_connector_error_for_user( $error ) {
            if ( ! is_wp_error( $error ) ) {
                return $error;
            }

            if ( $this->is_connector_timeout_error( $error ) ) {
                return new WP_Error(
                    'yamandu_ai_request_timeout',
                    __( 'The AI provider did not respond before the request deadline. Your model selection was preserved. For long articles with Pro models, the hosting PHP/web-server time limits may also need to allow at least 180 seconds; you may retry after checking that no draft was created.', 'yamandu-native-ai-content-creator' ),
                    array( 'original_code' => $error->get_error_code(), 'original_message' => $error->get_error_message() )
                );
            }

            if ( $this->is_connector_authentication_error( $error ) ) {
                return new WP_Error(
                    'yamandu_connector_authentication_failed',
                    __( 'The selected AI connector or model could not authenticate with the provider. Disable the failing API/provider in WordPress Connectors and use the legacy Gemini API integration in Yamandu settings, or choose Automatic recommended only when you want WordPress to try another connected model.', 'yamandu-native-ai-content-creator' ),
                    array(
                        'status'           => $this->error_status_code( $error ),
                        'original_code'    => $error->get_error_code(),
                        'original_message' => $error->get_error_message(),
                    )
                );
            }

            if ( $error->get_error_code() === 'yamandu_selected_connector_model_unavailable' ) {
                return $error;
            }

            return $error;
        }

        private function is_connector_timeout_error( $error ) {
            if ( ! is_wp_error( $error ) ) {
                return false;
            }
            $code = strtolower( (string) $error->get_error_code() );
            $message = strtolower( (string) $error->get_error_message() );
            return strpos( $code, 'timeout' ) !== false
                || strpos( $message, 'curl error 28' ) !== false
                || strpos( $message, 'operation timed out' ) !== false
                || strpos( $message, 'timed out after' ) !== false;
        }

        private function is_connector_authentication_error( $error ) {
            if ( ! is_wp_error( $error ) ) {
                return false;
            }

            if ( $this->error_status_code( $error ) === 401 ) {
                return true;
            }

            $message = strtolower( (string) $error->get_error_message() );
            $data    = $error->get_error_data();
            if ( is_array( $data ) || is_object( $data ) ) {
                $message .= ' ' . strtolower( wp_json_encode( $data ) );
            }

            return strpos( $message, 'access_token_type_unsupported' ) !== false
                || strpos( $message, 'unauthenticated' ) !== false
                || strpos( $message, 'invalid authentication credentials' ) !== false
                || strpos( $message, 'oauth 2 access token' ) !== false;
        }

        private function legacy_fallback_after_connector_error( $connector_error, $prompt, $schema, $args, $type ) {
            if ( ! is_wp_error( $connector_error ) || ! $this->legacy_configured() ) {
                return null;
            }
            // Do not duplicate an expensive request when its result may simply
            // be delayed, nor use a second paid provider to evade rate limits.
            if ( $this->json_recovery_attempted( $connector_error ) || ( ( $args['task'] ?? '' ) !== 'image_metadata' && $this->is_recoverable_json_error( $connector_error ) ) || $this->is_connector_timeout_error( $connector_error )
                || in_array( $this->error_status_code( $connector_error ), array( 429, 500, 502, 503, 504 ), true ) ) {
                return null;
            }
            $capability = $type === 'image' ? 'image' : 'text';
            if ( $this->get_model_preference_value_from_args( $args, $capability ) !== '' ) {
                return null; // A manually selected model must not be silently replaced.
            }

            if ( $type === 'json' ) {
                return $this->legacy_generate_json( $prompt, $schema, $args );
            }

            if ( $type === 'image' ) {
                return $this->legacy_generate_image( $prompt, $args );
            }

            return $this->legacy_generate_text( $prompt, $args );
        }

        private function legacy_configured() {
            $options = $this->options();
            return ! empty( $options['api_key'] );
        }

        private function legacy_generate_text( $prompt, $args = array() ) {
            if ( ! is_object( $this->api_client ) || ! method_exists( $this->api_client, 'call_gemini_api' ) ) {
                return new WP_Error( 'yamandu_api_client_unavailable', __( 'API client is not available.', 'yamandu-native-ai-content-creator' ) );
            }

            $options = $this->options();
            $api_key = isset( $options['api_key'] ) ? trim( (string) $options['api_key'] ) : '';
            if ( $api_key === '' ) {
                return new WP_Error( 'yamandu_missing_api_key', __( 'API key is missing.', 'yamandu-native-ai-content-creator' ) );
            }

            $model = isset( $options['model'] ) ? $this->sanitize_model( $options['model'] ) : 'gemini-3.8-flash';
            if ( $model === '' ) {
                $model = 'gemini-3.8-flash';
            }

            $generation_config = array(
                'temperature'     => array_key_exists( 'temperature', $args ) ? (float) $args['temperature'] : 0.7,
                'maxOutputTokens' => array_key_exists( 'max_tokens', $args ) ? absint( $args['max_tokens'] ) : 8192,
            );

            if ( ! empty( $args['response_schema'] ) && is_array( $args['response_schema'] ) ) {
                $generation_config['responseMimeType'] = 'application/json';
                $generation_config['responseSchema'] = $args['response_schema'];
            }

            $res = $this->api_client->call_gemini_api(
                array(
                    'contents' => array(
                        array(
                            'role'  => 'user',
                            'parts' => array(
                                array( 'text' => $prompt ),
                            ),
                        ),
                    ),
                    'generationConfig' => $generation_config,
                ),
                $model,
                array(
                    'api_key' => $api_key,
                    'timeout' => isset( $args['timeout'] ) ? absint( $args['timeout'] ) : 120,
                    'version' => 'v1beta',
                )
            );

            if ( is_wp_error( $res ) ) {
                return $res;
            }

            $text = '';
            if ( isset( $res['candidates'][0]['content']['parts'] ) && is_array( $res['candidates'][0]['content']['parts'] ) ) {
                foreach ( $res['candidates'][0]['content']['parts'] as $part ) {
                    if ( is_array( $part ) && empty( $part['thought'] ) && isset( $part['text'] ) ) {
                        $text .= (string) $part['text'];
                    }
                }
            }

            if ( trim( $text ) === '' ) {
                return new WP_Error( 'yamandu_empty_text_response', __( 'The AI provider returned no text output.', 'yamandu-native-ai-content-creator' ) );
            }

            return $text;
        }

        private function legacy_generate_json( $prompt, $schema, $args = array() ) {
            $args = is_array( $args ) ? $args : array();
            $args['temperature'] = isset( $args['temperature'] ) ? (float) $args['temperature'] : 0.2;
            $args['max_tokens']  = isset( $args['max_tokens'] ) ? absint( $args['max_tokens'] ) : 2048;

            $args['response_schema'] = $schema;
            $text = $this->legacy_generate_text( $prompt, $args );
            if ( is_wp_error( $text ) ) {
                return $text;
            }
            return $this->decode_json_from_ai_output( $text, ( $args['task'] ?? '' ) === 'image_metadata' ? array() : $schema );
        }

        private function legacy_generate_image( $prompt, $args = array() ) {
            if ( is_object( $this->api_client ) && method_exists( $this->api_client, 'call_image_generation_api' ) ) {
                $args = is_array( $args ) ? $args : array();
                if ( empty( $args['model'] ) ) {
                    $options = $this->options();
                    if ( ! empty( $options['image_generation_model'] ) ) {
                        $args['model'] = (string) $options['image_generation_model'];
                    }
                }
                return $this->api_client->call_image_generation_api( $prompt, $args );
            }

            return new WP_Error( 'yamandu_image_generator_unavailable', __( 'Image generator is not available.', 'yamandu-native-ai-content-creator' ) );
        }

        private function normalize_json_schema( $schema ) {
            if ( ! is_array( $schema ) ) {
                return array();
            }

            $normalized = array();
            foreach ( $schema as $key => $value ) {
                if ( $key === 'type' && is_string( $value ) ) {
                    $normalized[ $key ] = strtolower( $value );
                    continue;
                }
                if ( is_array( $value ) ) {
                    $normalized[ $key ] = $this->normalize_json_schema( $value );
                    continue;
                }
                $normalized[ $key ] = $value;
            }

            return $normalized;
        }

        private function normalize_capability( $capability ) {
            $capability = sanitize_key( (string) $capability );
            return $capability === 'image' || $capability === 'image_generation' ? 'image' : 'text';
        }

        private function sanitize_model( $model ) {
            $model = is_string( $model ) ? trim( $model ) : '';
            if ( is_object( $this->core ) && method_exists( $this->core, 'utils' ) ) {
                $utils = $this->core->utils();
                if ( is_object( $utils ) && method_exists( $utils, 'sanitize_model' ) ) {
                    return $utils->sanitize_model( $model );
                }
            }
            $model = preg_replace( '/[^a-zA-Z0-9._:-]/', '', $model );
            return class_exists( 'YAMANDU_Utils' ) ? YAMANDU_Utils::normalize_model_alias( $model ) : ( $model === 'gemini-3.5-flash' ? 'gemini-3.6-flash' : $model );
        }

        private function assert_third_party_requests_enabled() {
            $options = $this->options();
            if ( ! empty( $options['enable_third_party_requests'] ) ) {
                return true;
            }

            return new WP_Error(
                'yamandu_third_party_requests_disabled',
                __( 'Third-party requests are disabled. Enable consent in the plugin settings to continue.', 'yamandu-native-ai-content-creator' )
            );
        }

        private function options() {
            if ( is_object( $this->core ) && method_exists( $this->core, 'options' ) ) {
                $options = $this->core->options();
                return is_array( $options ) ? $options : array();
            }

            $options = get_option( 'yamandu_options', array() );
            return is_array( $options ) ? $options : array();
        }

        private function get_option_value( $key, $default = '' ) {
            $options = $this->options();
            return is_array( $options ) && array_key_exists( $key, $options ) ? $options[ $key ] : $default;
        }
    }
}
