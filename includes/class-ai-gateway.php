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
                $output = $builder->generate_text();
            } catch ( Throwable $e ) {
                return new WP_Error( 'yamandu_connector_text_error', $e->getMessage() );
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
                    if ( ! $this->should_retry_text_generation_with_next_model( $result ) ) {
                        continue;
                    }
                }

                if ( is_wp_error( $last_error ) ) {
                    return $last_error;
                }
            }

            return $this->connector_generate_json_once( $prompt, $schema, $args );
        }

        private function connector_generate_json_once( $prompt, $schema, $args = array() ) {
            $manual_error = $this->manual_model_preference_error( $args, 'text' );
            if ( is_wp_error( $manual_error ) ) {
                return $manual_error;
            }

            $builder = $this->build_ai_prompt( $prompt, $args );
            if ( is_wp_error( $builder ) ) {
                return $builder;
            }

            try {
                $builder = $builder->as_json_response( $this->normalize_json_schema( $schema ) );
                $output  = $builder->generate_text();
            } catch ( Throwable $e ) {
                $output = new WP_Error( 'yamandu_connector_json_error', $e->getMessage() );
            }

            if ( ! is_wp_error( $output ) ) {
                $decoded = $this->decode_json_from_ai_output( $output );
                if ( ! is_wp_error( $decoded ) ) {
                    return $decoded;
                }
                $output = $decoded;
            }

            $task = isset( $args['task'] ) ? sanitize_key( (string) $args['task'] ) : '';
            if ( $task !== 'image_metadata' ) {
                return is_wp_error( $output ) ? $output : new WP_Error( 'yamandu_invalid_json_response', __( 'The AI provider did not return valid JSON.', 'yamandu-native-ai-content-creator' ) );
            }

            $plain_prompt = rtrim( (string) $prompt ) . "\n\nReturn a single valid JSON object only. Do not use markdown, code fences, labels, explanations or extra text.";
            $plain_args = is_array( $args ) ? $args : array();
            unset( $plain_args['response_schema'] );

            $plain_text = $this->connector_generate_text( $plain_prompt, $plain_args );
            if ( is_wp_error( $plain_text ) ) {
                return $plain_text;
            }

            return $this->decode_json_from_ai_output( $plain_text );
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

            $code = (string) $error->get_error_code();
            if ( in_array( $code, array( 'yamandu_empty_text_response', 'yamandu_invalid_json_response' ), true ) ) {
                return true;
            }

            $status = $this->error_status_code( $error );
            if ( in_array( $status, array( 400, 401, 403, 404, 429 ), true ) ) {
                return true;
            }

            $message = strtolower( (string) $error->get_error_message() );
            return strpos( $message, 'no text output' ) !== false || strpos( $message, 'valid json' ) !== false || strpos( $message, 'unsupported' ) !== false || strpos( $message, 'not support' ) !== false;
        }

        private function decode_json_from_ai_output( $output ) {
            if ( is_array( $output ) ) {
                if ( $this->is_associative_array( $output ) ) {
                    return $output;
                }
                if ( isset( $output[0] ) && is_array( $output[0] ) ) {
                    return $output[0];
                }
            }

            $text = trim( $this->extract_text_from_ai_output( $output ) );
            if ( $text === '' ) {
                return new WP_Error( 'yamandu_empty_text_response', __( 'The AI provider returned no text output.', 'yamandu-native-ai-content-creator' ) );
            }

            $decoded = json_decode( $text, true );
            if ( is_array( $decoded ) ) {
                return $decoded;
            }

            $json = $this->extract_first_json_object( $text );
            if ( $json !== '' ) {
                $decoded = json_decode( $json, true );
                if ( is_array( $decoded ) ) {
                    return $decoded;
                }
            }

            return new WP_Error( 'yamandu_invalid_json_response', __( 'The AI provider did not return valid JSON.', 'yamandu-native-ai-content-creator' ) );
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
                $text = '';
                foreach ( array( 'text', 'output_text', 'content', 'message', 'result' ) as $key ) {
                    if ( isset( $output[ $key ] ) ) {
                        $text .= $this->extract_text_from_ai_output( $output[ $key ] );
                    }
                }

                if ( isset( $output['candidates'][0]['content']['parts'] ) && is_array( $output['candidates'][0]['content']['parts'] ) ) {
                    foreach ( $output['candidates'][0]['content']['parts'] as $part ) {
                        if ( is_array( $part ) && isset( $part['text'] ) ) {
                            $text .= (string) $part['text'];
                        }
                    }
                }

                if ( isset( $output['choices'][0]['message']['content'] ) ) {
                    $text .= $this->extract_text_from_ai_output( $output['choices'][0]['message']['content'] );
                }

                if ( isset( $output['output'] ) && is_array( $output['output'] ) ) {
                    foreach ( $output['output'] as $item ) {
                        $text .= $this->extract_text_from_ai_output( $item );
                    }
                }

                return $text;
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

            foreach ( $attempts as $attempt_args ) {
                $builder = $this->build_ai_prompt( $prompt, $attempt_args );
                if ( is_wp_error( $builder ) ) {
                    $last_error = $builder;
                    continue;
                }

                try {
                    $file = $builder->generate_image();
                } catch ( Throwable $e ) {
                    $file = new WP_Error( 'yamandu_connector_image_error', $e->getMessage() );
                }

                if ( ! is_wp_error( $file ) ) {
                    return $this->file_to_image_array( $file );
                }

                $last_error = $file;
                if ( ! $this->should_retry_image_generation_with_next_model( $file ) ) {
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
            return in_array( $status, array( 400, 401, 403, 404 ), true );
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
            if ( preg_match( '/\b(400|401|403|404|429)\b/', $message, $m ) ) {
                return absint( $m[1] );
            }

            return 0;
        }

        private function build_ai_prompt( $prompt, $args = array() ) {
            if ( ! $this->is_ai_client_available() ) {
                return new WP_Error( 'yamandu_ai_client_unavailable', __( 'WordPress AI Client is not available.', 'yamandu-native-ai-content-creator' ) );
            }

            $args       = is_array( $args ) ? $args : array();
            $builder    = wp_ai_client_prompt( $prompt );
            $preference = $this->get_model_preference_from_args( $args, isset( $args['capability'] ) ? $args['capability'] : 'text' );

            $temperature = array_key_exists( 'temperature', $args ) ? (float) $args['temperature'] : null;
            if ( $temperature !== null && ! $this->preference_uses_claude_5( $preference ) && ! $this->preference_uses_gemini_3_plus( $preference ) ) {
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
                } catch ( Throwable $e ) {}
            }

            if ( ! empty( $preference['models'] ) ) {
                try {
                    $builder = call_user_func_array( array( $builder, 'using_model_preference' ), $preference['models'] );
                } catch ( Throwable $e ) {}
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

            if ( empty( $preference['models'] ) ) {
                foreach ( $this->get_connected_models_for_capability( $capability, $task ) as $item ) {
                    $model_id = isset( $item['model_id'] ) ? $this->sanitize_model( (string) $item['model_id'] ) : '';
                    if ( $model_id !== '' ) {
                        $preference['models'][] = $model_id;
                    }
                }
            }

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
                    $model_id = $this->sanitize_model( $this->metadata_value( $model, 'getId', 'id' ) );
                    if ( $model_id === '' ) {
                        continue;
                    }

                    $rank = $this->curated_model_rank( $provider_id, $provider_name, $model_id, $capability, $task );
                    if ( $rank === false ) {
                        continue;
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
                        'label'       => isset( $curated['label'] ) ? (string) $curated['label'] : $this->friendly_model_label( $model_id ),
                        'rank'        => $rank,
                    );
                }
            }

            $items = $this->dedupe_model_items( (array) apply_filters( 'yamandu_connected_model_options', $items, $capability, $task, $this ) );
            $items = $this->sort_curated_model_items( $items );
            $items = $this->limit_curated_model_items( $items, $capability, $task );

            return $items;
        }

        private function curated_models_for_provider( $provider_id, $provider_name, $capability, $task ) {
            $family     = $this->provider_family( $provider_id, $provider_name );
            $capability = $this->normalize_capability( $capability );
            $task       = sanitize_key( (string) $task );

            if ( $family === '' ) {
                return array();
            }

            if ( $capability === 'image' || $task === 'image_generation' ) {
                if ( $family === 'google' ) {
                    return array(
                        array( 'model_id' => 'gemini-nano-banana-2.1', 'label' => 'Gemini Nano Banana 2.1', 'rank' => 5 ),
                        array( 'model_id' => 'gemini-3.1-flash-image', 'label' => 'Gemini 3.1 Flash Image (Nano Banana 2)', 'rank' => 10 ),
                        array( 'model_id' => 'gemini-3.1-flash-lite-image', 'label' => 'Gemini 3.1 Flash-Lite Image (Nano Banana 2 Lite)', 'rank' => 20 ),
                        array( 'model_id' => 'gemini-3-pro-image', 'label' => 'Gemini 3 Pro Image (Nano Banana Pro)', 'rank' => 30 ),
                        array( 'model_id' => 'gemini-2.5-flash-image', 'label' => 'Gemini 2.5 Flash Image (Nano Banana)', 'rank' => 40 ),
                    );
                }

                if ( $family === 'openai' ) {
                    return array(
                        array( 'model_id' => 'gpt-image-2.5-sunburst', 'label' => 'GPT Image 2.5 Sunburst', 'rank' => 10 ),
                        array( 'model_id' => 'gpt-image-2.5-flare', 'label' => 'GPT Image 2.5 Flare', 'rank' => 20 ),
                        array( 'model_id' => 'gpt-image-2', 'label' => 'GPT Image 2', 'rank' => 30 ),
                    );
                }

                return array();
            }

            if ( $family === 'google' ) {
                return array(
                    array( 'model_id' => 'gemini-3.8-flash', 'label' => 'Gemini 3.8 Flash', 'rank' => 10 ),
                    array( 'model_id' => 'gemini-3.7-flash', 'label' => 'Gemini 3.7 Flash', 'rank' => 20 ),
                    array( 'model_id' => 'gemini-3.6-flash', 'label' => 'Gemini 3.6 Flash', 'rank' => 20 ),
                    array( 'model_id' => 'gemini-3.5-flash', 'label' => 'Gemini 3.5 Flash', 'rank' => 30 ),
                    array( 'model_id' => 'gemini-3.5-flash-lite', 'label' => 'Gemini 3.5 Flash-Lite', 'rank' => 40 ),
                    array( 'model_id' => 'gemini-3.1-flash-lite', 'label' => 'Gemini 3.1 Flash-Lite', 'rank' => 50 ),
                );
            }

            if ( $family === 'openai' ) {
                return array(
                    array( 'model_id' => 'gpt-6.1-sol', 'label' => 'GPT-6.1 Sol', 'rank' => 10 ),
                    array( 'model_id' => 'gpt-6-astra', 'label' => 'GPT-6 Astra', 'rank' => 20 ),
                    array( 'model_id' => 'gpt-6-luna', 'label' => 'GPT-6 Luna', 'rank' => 30 ),
                    array( 'model_id' => 'gpt-5.6-sol', 'label' => 'GPT-5.6 Sol', 'rank' => 40 ),
                    array( 'model_id' => 'gpt-5.6-terra', 'label' => 'GPT-5.6 Terra', 'rank' => 20 ),
                    array( 'model_id' => 'gpt-5.6-luna', 'label' => 'GPT-5.6 Luna', 'rank' => 30 ),
                );
            }

            if ( $family === 'anthropic' ) {
                return array(
                    array( 'model_id' => 'claude-sonnet-5-5', 'label' => 'Claude Sonnet 5.5', 'rank' => 10 ),
                    array( 'model_id' => 'claude-opus-5-5', 'label' => 'Claude Opus 5.5', 'rank' => 20 ),
                    array( 'model_id' => 'claude-fable-5-1', 'label' => 'Claude Fable 5.1', 'rank' => 30 ),
                    array( 'model_id' => 'claude-haiku-5-5', 'label' => 'Claude Haiku 5.5', 'rank' => 40 ),
                    array( 'model_id' => 'claude-fable-5', 'label' => 'Claude Fable 5', 'rank' => 50 ),
                    array( 'model_id' => 'claude-opus-5', 'label' => 'Claude Opus 5', 'rank' => 20 ),
                    array( 'model_id' => 'claude-sonnet-5', 'label' => 'Claude Sonnet 5', 'rank' => 30 ),
                    array( 'model_id' => 'claude-haiku-4-5-20251001', 'label' => 'Claude Haiku 4.5', 'rank' => 40 ),
                );
            }

            return array();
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
            $family     = $this->provider_family( $provider_id, $provider_name );
            $model      = strtolower( (string) $model_id );
            $capability = $this->normalize_capability( $capability );
            $task       = sanitize_key( (string) $task );

            if ( $family === '' ) {
                return false;
            }

            if ( preg_match( '/(?:embedding|embed|tts|speech|audio|realtime|transcrib|moderation|search|deprecated|retired)/', $model ) ) {
                return false;
            }

            if ( $capability === 'image' || $task === 'image_generation' ) {
                if ( $family === 'openai' ) {
                    $image_ranks = array( 'gpt-image-2.5-sunburst' => 10, 'gpt-image-2.5-flare' => 20, 'gpt-image-2' => 30 );
                    return isset( $image_ranks[ $model ] ) ? $image_ranks[ $model ] : false;
                }

                if ( $family === 'google' ) {
                    $image_ranks = array(
                        'gemini-nano-banana-2.1'      => 5,
                        'gemini-3.1-flash-image'      => 10,
                        'gemini-3.1-flash-lite-image' => 20,
                        'gemini-3-pro-image'           => 30,
                        'gemini-2.5-flash-image'       => 40,
                    );
                    return isset( $image_ranks[ $model ] ) ? $image_ranks[ $model ] : false;
                }

                return false;
            }

            if ( strpos( $model, 'image' ) !== false || strpos( $model, 'imagen' ) !== false || strpos( $model, 'dall-e' ) !== false || strpos( $model, 'dalle' ) !== false ) {
                return false;
            }

            if ( $family === 'openai' ) {
                $openai_ranks = array(
                    'gpt-6.1-sol'   => 10,
                    'gpt-6-astra'   => 20,
                    'gpt-6-luna'    => 30,
                    'gpt-5.6-sol'   => 40,
                    'gpt-5.6'       => 11,
                    'gpt-5.6-terra' => 20,
                    'gpt-5.6-luna'  => 30,
                    'gpt-5.5'       => 60,
                    'gpt-5.4'       => 70,
                    'gpt-5.4-mini'  => 80,
                    'gpt-5'         => 90,
                    'gpt-4.1'       => 100,
                );
                return isset( $openai_ranks[ $model ] ) ? $openai_ranks[ $model ] : false;
            }

            if ( $family === 'google' ) {
                $google_ranks = array(
                    'gemini-3.8-flash'       => 10,
                    'gemini-3.7-flash'       => 20,
                    'gemini-3.6-flash'       => 20,
                    'gemini-3.5-flash'       => 30,
                    'gemini-3.5-flash-lite'  => 40,
                    'gemini-3.1-flash-lite'  => 50,
                    'gemini-3.1-pro-preview' => 60,
                    'gemini-3-flash-preview' => 70,
                    'gemini-2.5-pro'         => 80,
                    'gemini-2.5-flash'       => 90,
                );
                return isset( $google_ranks[ $model ] ) ? $google_ranks[ $model ] : false;
            }

            if ( $family === 'anthropic' ) {
                $anthropic_ranks = array(
                    'claude-sonnet-5-5'          => 10,
                    'claude-opus-5-5'            => 20,
                    'claude-fable-5-1'           => 30,
                    'claude-haiku-5-5'           => 40,
                    'claude-fable-5'              => 50,
                    'claude-opus-5'               => 20,
                    'claude-sonnet-5'             => 30,
                    'claude-haiku-4-5-20251001'   => 40,
                    'claude-haiku-4-5'             => 41,
                );
                return isset( $anthropic_ranks[ $model ] ) ? $anthropic_ranks[ $model ] : false;
            }

            return false;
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

        private function limit_curated_model_items( $items, $capability, $task ) {
            $limit = $this->normalize_capability( $capability ) === 'image' || sanitize_key( (string) $task ) === 'image_generation' ? 6 : 5;
            $seen  = array();
            $out   = array();

            foreach ( $items as $item ) {
                $provider = isset( $item['provider_id'] ) ? (string) $item['provider_id'] : '';
                if ( $provider === '' ) {
                    $provider = 'unknown';
                }
                if ( ! isset( $seen[ $provider ] ) ) {
                    $seen[ $provider ] = 0;
                }
                if ( $seen[ $provider ] >= $limit ) {
                    continue;
                }
                $seen[ $provider ]++;
                $out[] = $item;
            }

            return $out;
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
                if ( $value === '' || isset( $seen[ $value ] ) ) {
                    continue;
                }

                $seen[ $value ] = true;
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
                    if ( is_array( $part ) && isset( $part['text'] ) ) {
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

            $text = $this->legacy_generate_text( $prompt, $args );
            if ( is_wp_error( $text ) ) {
                return $text;
            }

            $decoded = json_decode( trim( (string) $text ), true );
            if ( ! is_array( $decoded ) ) {
                return new WP_Error( 'yamandu_invalid_json_response', __( 'The AI provider did not return valid JSON.', 'yamandu-native-ai-content-creator' ) );
            }

            return $decoded;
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
            return preg_replace( '/[^a-zA-Z0-9._:-]/', '', $model );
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
