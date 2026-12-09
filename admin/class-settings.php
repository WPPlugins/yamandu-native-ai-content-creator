<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! class_exists( 'YAMANDU_Settings' ) ) {

    final class YAMANDU_Settings {

        private $core;
        private $utils;
        private $api_client;
        private $ai_gateway;

        private $menu_slug = 'yamandu-settings';
        private $option_group = 'yamandu_group';

        public function __construct( $core ) {
            $this->core       = $core;
            $this->utils      = is_object( $core ) && method_exists( $core, 'utils' ) ? $core->utils() : null;
            $this->api_client = is_object( $core ) && method_exists( $core, 'api_client' ) ? $core->api_client() : null;
            $this->ai_gateway = is_object( $core ) && method_exists( $core, 'ai_gateway' ) ? $core->ai_gateway() : null;

            add_action( 'admin_init', array( $this, 'register_settings' ) );
        }

        public function register_settings() {
            register_setting(
                $this->option_group,
                $this->option_name(),
                array(
                    'type'              => 'array',
                    'sanitize_callback' => array( $this, 'sanitize_options' ),
                    'default'           => $this->defaults(),
                )
            );

            add_settings_section(
                'yamandu_section_api',
                $this->connector_mode() ? __( 'AI connection', 'yamandu-native-ai-content-creator' ) : __( 'API', 'yamandu-native-ai-content-creator' ),
                array( $this, 'render_section_api' ),
                $this->menu_slug
            );

            if ( $this->connector_mode() ) {
                add_settings_field(
                    'yamandu_connector_status',
                    __( 'Connection source', 'yamandu-native-ai-content-creator' ),
                    array( $this, 'render_field_connector_status' ),
                    $this->menu_slug,
                    'yamandu_section_api'
                );

                add_settings_section(
                    'yamandu_section_legacy_api',
                    __( 'Legacy Gemini fallback', 'yamandu-native-ai-content-creator' ),
                    array( $this, 'render_section_legacy_api' ),
                    $this->menu_slug
                );

                add_settings_field(
                    'yamandu_api_key',
                    __( 'Google API key', 'yamandu-native-ai-content-creator' ),
                    array( $this, 'render_field_api_key' ),
                    $this->menu_slug,
                    'yamandu_section_legacy_api'
                );

                add_settings_field(
                    'yamandu_model',
                    __( 'Gemini model', 'yamandu-native-ai-content-creator' ),
                    array( $this, 'render_field_model' ),
                    $this->menu_slug,
                    'yamandu_section_legacy_api'
                );

                add_settings_field(
                    'yamandu_image_generation_model',
                    __( 'Image generation model', 'yamandu-native-ai-content-creator' ),
                    array( $this, 'render_field_image_generation_model' ),
                    $this->menu_slug,
                    'yamandu_section_legacy_api'
                );

                add_settings_section(
                    'yamandu_section_models',
                    __( 'AI models', 'yamandu-native-ai-content-creator' ),
                    array( $this, 'render_section_models' ),
                    $this->menu_slug
                );

                $model_fields = array(
                    'yamandu_text_model_preference'           => __( 'Editorial text model', 'yamandu-native-ai-content-creator' ),
                    'yamandu_title_model_preference'          => __( 'Title model', 'yamandu-native-ai-content-creator' ),
                    'yamandu_excerpt_model_preference'        => __( 'Excerpt model', 'yamandu-native-ai-content-creator' ),
                    'yamandu_image_metadata_model_preference' => __( 'Image metadata model', 'yamandu-native-ai-content-creator' ),
                    'yamandu_image_generation_model_preference' => __( 'Image generation model', 'yamandu-native-ai-content-creator' ),
                );

                foreach ( $model_fields as $key => $label ) {
                    add_settings_field(
                        $key,
                        $label,
                        array( $this, 'render_field_connector_model_preference' ),
                        $this->menu_slug,
                        'yamandu_section_models',
                        array( 'key' => $key )
                    );
                }
            } else {
                add_settings_field(
                    'yamandu_api_key',
                    __( 'Google API key', 'yamandu-native-ai-content-creator' ),
                    array( $this, 'render_field_api_key' ),
                    $this->menu_slug,
                    'yamandu_section_api'
                );

                add_settings_field(
                    'yamandu_model',
                    __( 'Gemini model', 'yamandu-native-ai-content-creator' ),
                    array( $this, 'render_field_model' ),
                    $this->menu_slug,
                    'yamandu_section_api'
                );

                add_settings_field(
                    'yamandu_image_generation_model',
                    __( 'Image generation model', 'yamandu-native-ai-content-creator' ),
                    array( $this, 'render_field_image_generation_model' ),
                    $this->menu_slug,
                    'yamandu_section_api'
                );
            }

            add_settings_section(
                'yamandu_section_generation',
                __( 'Manual generation', 'yamandu-native-ai-content-creator' ),
                array( $this, 'render_section_generation' ),
                $this->menu_slug
            );

            add_settings_field(
                'yamandu_generate_fields',
                __( 'Fields to generate', 'yamandu-native-ai-content-creator' ),
                array( $this, 'render_field_generate_fields' ),
                $this->menu_slug,
                'yamandu_section_generation'
            );

            add_settings_field(
                'yamandu_overwrite_generate',
                __( 'Overwrite behavior', 'yamandu-native-ai-content-creator' ),
                array( $this, 'render_field_overwrite_generate' ),
                $this->menu_slug,
                'yamandu_section_generation'
            );

            add_settings_section(
                'yamandu_section_privacy',
                __( 'Privacy and data handling', 'yamandu-native-ai-content-creator' ),
                array( $this, 'render_section_privacy' ),
                $this->menu_slug
            );

            add_settings_field(
                'yamandu_enable_third_party_requests',
                __( 'Third-party requests', 'yamandu-native-ai-content-creator' ),
                array( $this, 'render_field_enable_third_party_requests' ),
                $this->menu_slug,
                'yamandu_section_privacy'
            );

            add_settings_field(
                'yamandu_delete_data_on_uninstall',
                __( 'Data removal on uninstall', 'yamandu-native-ai-content-creator' ),
                array( $this, 'render_field_delete_data_on_uninstall' ),
                $this->menu_slug,
                'yamandu_section_privacy'
            );

            do_action( 'yamandu_register_settings', $this );
        }

        public function sanitize_options( $input ) {
            if ( ! current_user_can( 'manage_options' ) ) {
                return $this->options();
            }

            $input = is_array( $input ) ? $input : array();
            $old   = $this->options();
            $new   = $this->defaults();

            $api_key = isset( $input['api_key'] ) ? (string) $input['api_key'] : '';
            $api_key = trim( $api_key );

            if ( $api_key === '' ) {
                $api_key = isset( $old['api_key'] ) ? (string) $old['api_key'] : '';
            }

            $new['api_key'] = $api_key;

            $new['model'] = isset( $input['model'] ) ? (string) $input['model'] : ( isset( $old['model'] ) ? (string) $old['model'] : '' );
            $new['model'] = $this->sanitize_model( $new['model'] );
            if ( $new['model'] === '' ) {
                $new['model'] = 'gemini-3.8-flash';
            }

            $new['image_generation_model'] = isset( $input['image_generation_model'] ) ? (string) $input['image_generation_model'] : ( isset( $old['image_generation_model'] ) ? (string) $old['image_generation_model'] : '' );
            $new['image_generation_model'] = $this->sanitize_image_generation_model( $new['image_generation_model'] );

            foreach ( $this->connector_model_preference_keys() as $key ) {
                $new[ $key ] = isset( $input[ $key ] ) ? $this->sanitize_model( (string) $input[ $key ] ) : ( isset( $old[ $key ] ) ? $this->sanitize_model( (string) $old[ $key ] ) : '' );
            }

            $new['enable_third_party_requests'] = $this->to01( isset( $input['enable_third_party_requests'] ) ? $input['enable_third_party_requests'] : 0 );
            $new['delete_data_on_uninstall']    = $this->to01( isset( $input['delete_data_on_uninstall'] ) ? $input['delete_data_on_uninstall'] : 0 );
            $new['overwrite_generate']          = $this->to01( isset( $input['overwrite_generate'] ) ? $input['overwrite_generate'] : 0 );

            foreach ( $this->free_supported_fields() as $field => $label ) {
                $option_key = 'generate_' . $field;
                $new[ $option_key ] = $this->to01( isset( $input[ $option_key ] ) ? $input[ $option_key ] : 0 );
            }

            $old_key = isset( $old['api_key'] ) ? trim( (string) $old['api_key'] ) : '';

            $key_changed = false;
            if ( $old_key !== '' && $api_key !== '' ) {
                $key_changed = ! hash_equals( $old_key, $api_key );
            } elseif ( $old_key === '' && $api_key !== '' ) {
                $key_changed = true;
            } elseif ( $old_key !== '' && $api_key === '' ) {
                $key_changed = true;
            }

            $new['api_key_hash']  = $api_key !== '' ? $this->hash_api_key( $api_key ) : '';
            $new['api_validated'] = isset( $old['api_validated'] ) ? (int) $old['api_validated'] : 0;

            if ( isset( $input['api_validated'] ) && ! $key_changed ) {
                $new['api_validated'] = $this->to01( $input['api_validated'] );
            }

            if ( $key_changed ) {
                $new['api_validated'] = 0;
            }

            if ( $api_key === '' ) {
                $new['api_validated'] = 0;
                $new['api_key_hash']  = '';
            }

            do_action( 'yamandu_after_sanitize_options', $input, $old, $new, $this );

            return $new;
        }

        public function render_settings_page() {
            if ( ! current_user_can( 'manage_options' ) ) {
                wp_die( esc_html__( 'You do not have permission to access this page.', 'yamandu-native-ai-content-creator' ) );
            }

            $opts = $this->options();
            $third_party_enabled = ! empty( $opts['enable_third_party_requests'] );

            echo '<div class="wrap yamandu-settings-wrap">';
            echo '<header class="yamandu-settings-header"><div><h1>' . esc_html__( 'Yamandu', 'yamandu-native-ai-content-creator' ) . ' <span>' . esc_html__( 'Native AI Content Creator', 'yamandu-native-ai-content-creator' ) . '</span></h1>';
            echo '<p>' . esc_html__( 'Create editorial content and images, improve media metadata and streamline publishing with AI inside WordPress.', 'yamandu-native-ai-content-creator' ) . '</p></div>';
            echo '<span class="yamandu-settings-version">v' . esc_html( YAMANDU_VERSION ) . '</span></header>';

            settings_errors();

            if ( ! $third_party_enabled ) {
                echo '<div class="notice notice-warning"><p>';
                echo esc_html__( 'Third-party requests are currently disabled. AI generation remains unavailable until you enable consent below and save the settings.', 'yamandu-native-ai-content-creator' );
                echo '</p></div>';
            }

            do_action( 'yamandu_before_settings_form', $this, $opts );

            echo '<form method="post" action="options.php">';
            settings_fields( $this->option_group );
            do_settings_sections( $this->menu_slug );
            submit_button( __( 'Save changes', 'yamandu-native-ai-content-creator' ) );
            echo '</form>';

            do_action( 'yamandu_after_settings_form', $this, $opts );

            echo '</div>';
        }

        public function render_section_api() {
            if ( $this->connector_mode() ) {
                echo '<p>' . esc_html__( 'Yamandu is using the native WordPress connectors and AI Client when a compatible provider is configured. Manage provider credentials in Settings > Connectors.', 'yamandu-native-ai-content-creator' ) . '</p>';
                return;
            }

            $console = 'https://console.cloud.google.com/';
            $gemini  = 'https://console.cloud.google.com/apis/library/generativelanguage.googleapis.com';
            $creds   = 'https://console.cloud.google.com/apis/credentials';

            echo '<p>' . esc_html__( 'Follow the steps below to configure a Gemini API key and enable the Gemini API in Google Cloud.', 'yamandu-native-ai-content-creator' ) . '</p>';
            echo '<ol class="yamandu-steps">';
            echo '<li>' . esc_html__( 'In the', 'yamandu-native-ai-content-creator' ) . ' ';
            echo wp_kses_post( '<a href="' . esc_url( $console ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Google Cloud Console', 'yamandu-native-ai-content-creator' ) . '</a>' );
            echo ' ' . esc_html__( 'select (or create) a project.', 'yamandu-native-ai-content-creator' ) . '</li>';
            echo '<li>' . esc_html__( 'Activate billing for the project and enable the', 'yamandu-native-ai-content-creator' ) . ' ';
            echo wp_kses_post( '<a href="' . esc_url( $gemini ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Gemini API', 'yamandu-native-ai-content-creator' ) . '</a>' );
            echo '.</li>';
            echo '<li>' . esc_html__( 'Create an', 'yamandu-native-ai-content-creator' ) . ' ';
            echo wp_kses_post( '<a href="' . esc_url( $creds ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'API key', 'yamandu-native-ai-content-creator' ) . '</a>' );
            echo ' ' . esc_html__( 'in APIs & Services > Credentials and restrict it to the Gemini API when possible.', 'yamandu-native-ai-content-creator' ) . '</li>';
            echo '<li>' . esc_html__( 'Paste the key here, enable third-party requests below, click “Validate API Key”, choose the Gemini model, and save changes.', 'yamandu-native-ai-content-creator' ) . '</li>';
            echo '</ol>';
        }

        public function render_section_legacy_api() {
            echo '<p>' . esc_html__( 'Optional fallback for sites where a connected AI provider or a selected connector model returns authentication or capability errors. If a connector does not work in this environment, disable the failing API/provider in Settings > Connectors and use the legacy Gemini API integration below.', 'yamandu-native-ai-content-creator' ) . '</p>';
        }

        public function render_section_models() {
            echo '<p>' . esc_html__( 'Select the models used by WordPress AI Connectors for editorial text, titles, excerpts, image metadata and images (including Pro Draft Builder). The Gemini options above control direct API requests and fallback operations only. Automatic recommended lets WordPress select a compatible model; manually selected models are verified and never silently replaced.', 'yamandu-native-ai-content-creator' ) . '</p>';
        }

        public function render_field_connector_status() {
            $status = is_object( $this->ai_gateway ) && method_exists( $this->ai_gateway, 'get_status' ) ? $this->ai_gateway->get_status() : array();
            $text_available  = ! empty( $status['text_available'] );
            $image_available = ! empty( $status['image_available'] );
            $url = is_object( $this->ai_gateway ) && method_exists( $this->ai_gateway, 'connectors_admin_url' ) ? $this->ai_gateway->connectors_admin_url() : admin_url( 'options-connectors.php' );

            echo '<p><span class="yamandu-badge ' . esc_attr( $text_available || $image_available ? 'yamandu-badge-valid' : 'yamandu-badge-warn' ) . '">';
            echo esc_html( $text_available || $image_available ? __( 'WordPress AI Client connected', 'yamandu-native-ai-content-creator' ) : __( 'No compatible AI provider detected', 'yamandu-native-ai-content-creator' ) );
            echo '</span></p>';
            echo '<p class="description">' . esc_html__( 'Text generation:', 'yamandu-native-ai-content-creator' ) . ' ' . esc_html( $text_available ? __( 'available', 'yamandu-native-ai-content-creator' ) : __( 'unavailable', 'yamandu-native-ai-content-creator' ) ) . ' · ' . esc_html__( 'Image generation:', 'yamandu-native-ai-content-creator' ) . ' ' . esc_html( $image_available ? __( 'available', 'yamandu-native-ai-content-creator' ) : __( 'unavailable', 'yamandu-native-ai-content-creator' ) ) . '</p>';
            echo '<p><a class="button button-secondary" href="' . esc_url( $url ) . '">' . esc_html__( 'Manage AI connectors', 'yamandu-native-ai-content-creator' ) . '</a></p>';
        }

        public function render_field_connector_model_preference( $args ) {
            $args = is_array( $args ) ? $args : array();
            $key  = isset( $args['key'] ) ? sanitize_key( (string) $args['key'] ) : '';
            if ( $key === '' ) {
                return;
            }

            $opts = $this->options();
            $selected = isset( $opts[ $key ] ) ? $this->sanitize_model( (string) $opts[ $key ] ) : '';
            $task       = $this->model_task_from_key( $key );
            $capability = $task === 'image_generation' ? 'image' : 'text';
            $models = is_object( $this->ai_gateway ) && method_exists( $this->ai_gateway, 'get_model_options' ) ? $this->ai_gateway->get_model_options( $capability, $task ) : array();

            if ( empty( $models ) ) {
                $models = array(
                    array(
                        'value'    => '',
                        'label'    => __( 'Automatic recommended', 'yamandu-native-ai-content-creator' ),
                        'provider' => '',
                    ),
                );
            }

            $automatic_label = __( 'Automatic recommended', 'yamandu-native-ai-content-creator' );
            $grouped          = array();
            $ungrouped        = array();
            $available_values = array( '' );

            foreach ( $models as $item ) {
                $value = isset( $item['value'] ) ? $this->sanitize_model( (string) $item['value'] ) : '';
                $label = isset( $item['label'] ) ? (string) $item['label'] : $value;

                if ( $value === '' ) {
                    if ( $label !== '' ) {
                        $automatic_label = $label;
                    }
                    continue;
                }

                $provider = isset( $item['provider'] ) ? trim( (string) $item['provider'] ) : '';
                $entry    = array(
                    'value' => $value,
                    'label' => $label,
                );

                $available_values[] = $value;

                if ( $provider === '' ) {
                    $ungrouped[] = $entry;
                    continue;
                }

                if ( ! isset( $grouped[ $provider ] ) ) {
                    $grouped[ $provider ] = array();
                }

                $grouped[ $provider ][] = $entry;
            }

            if ( $selected !== '' && ! in_array( $selected, $available_values, true ) ) {
                $ungrouped[] = array(
                    'value' => $selected,
                    /* translators: %s: saved AI model identifier. */
                    'label' => sprintf( __( '%s (saved; not currently listed)', 'yamandu-native-ai-content-creator' ), $selected ),
                );
                echo '<p class="description">' . esc_html__( 'This saved selection is not advertised by the connected provider. It will not be replaced silently; reconnect the provider or choose another model if requests fail.', 'yamandu-native-ai-content-creator' ) . '</p>';
            }

            uksort(
                $grouped,
                function( $a, $b ) {
                    return strcasecmp( (string) $b, (string) $a );
                }
            );

            echo '<select name="' . esc_attr( $this->option_name() . '[' . $key . ']' ) . '">';
            echo '<option value=""' . selected( $selected, '', false ) . '>' . esc_html( $automatic_label ) . '</option>';

            foreach ( $grouped as $provider => $provider_models ) {
                echo '<optgroup label="' . esc_attr( $provider ) . '">';
                foreach ( $provider_models as $item ) {
                    echo '<option value="' . esc_attr( $item['value'] ) . '"' . selected( $selected, $item['value'], false ) . '>' . esc_html( $item['label'] ) . '</option>';
                }
                echo '</optgroup>';
            }

            foreach ( $ungrouped as $item ) {
                echo '<option value="' . esc_attr( $item['value'] ) . '"' . selected( $selected, $item['value'], false ) . '>' . esc_html( $item['label'] ) . '</option>';
            }

            echo '</select>';

            if ( count( $models ) <= 1 ) {
                echo '<p class="description">' . esc_html__( 'No manually selectable compatible model was detected. WordPress can still use automatic model selection when a compatible provider is configured.', 'yamandu-native-ai-content-creator' ) . '</p>';
            }
        }

        public function render_section_generation() {
            echo '<p>' . esc_html__( 'Choose whether manual runs generate image titles, alt text, or both. The overwrite setting applies only to AI buttons; regenerate actions always replace eligible fields.', 'yamandu-native-ai-content-creator' ) . '</p>';
        }

        public function render_section_privacy() {
            echo '<p>' . esc_html__( 'Control whether the plugin may send data to configured third-party services and whether plugin data should be removed when uninstalling.', 'yamandu-native-ai-content-creator' ) . '</p>';
        }

        public function render_field_api_key() {
            $opts                = $this->options();
            $api_key             = isset( $opts['api_key'] ) ? (string) $opts['api_key'] : '';
            $validated           = ! empty( $opts['api_validated'] );
            $third_party_enabled = ! empty( $opts['enable_third_party_requests'] );

            echo '<div class="yamandu-field">';
            echo '<input type="password" class="regular-text" name="' . esc_attr( $this->option_name() . '[api_key]' ) . '" value="' . esc_attr( $api_key ) . '" autocomplete="off" spellcheck="false" />';
            echo '<input type="hidden" id="yamandu-api-validated" name="' . esc_attr( $this->option_name() . '[api_validated]' ) . '" value="' . esc_attr( $validated ? '1' : '0' ) . '" />';
            echo '<p class="description">' . esc_html__( 'A Gemini API key can be restricted to the Gemini API. External requests stay disabled until you enable consent below.', 'yamandu-native-ai-content-creator' ) . '</p>';
            echo '<div class="yamandu-inline-actions">';
            echo '<button type="button" class="button" id="yamandu-validate-key"';
            if ( ! $third_party_enabled ) {
                echo ' disabled="disabled" data-yamandu-consent-locked="1"';
            }
            echo '>' . esc_html__( 'Validate API Key', 'yamandu-native-ai-content-creator' ) . '</button>';
            echo '<button type="button" class="button button-secondary" id="yamandu-remove-key">' . esc_html__( 'Remove key', 'yamandu-native-ai-content-creator' ) . '</button>';
            echo '</div>';
            $badge = $validated ? esc_html__( 'Validated', 'yamandu-native-ai-content-creator' ) : esc_html__( 'Not validated', 'yamandu-native-ai-content-creator' );
            $cls   = $validated ? 'yamandu-badge-valid' : 'yamandu-badge-warn';
            echo '<p><span class="yamandu-badge ' . esc_attr( $cls ) . '">' . esc_html( $badge ) . '</span></p>';
            echo '<div class="yamandu-status" id="yamandu-key-status" aria-live="polite"></div>';
            echo '</div>';
        }

        public function render_field_model() {
            $opts  = $this->options();
            $model = isset( $opts['model'] ) ? (string) $opts['model'] : 'gemini-3.8-flash';
            $model = $this->sanitize_model( $model );
            if ( $model === '' ) {
                $model = 'gemini-3.8-flash';
            }

            $models = $this->get_models_for_ui( $opts );
            if ( ! is_array( $models ) || empty( $models ) ) {
                $models = array_keys( $this->gemini_text_models_for_ui() );
            }

            if ( ! in_array( $model, $models, true ) ) {
                array_unshift( $models, $model ); // Preserve a saved model even if API enumeration is stale.
                echo '<p class="description">' . esc_html__( 'This saved model was not returned by the most recent Gemini model listing; it remains selected until you change it.', 'yamandu-native-ai-content-creator' ) . '</p>';
            }

            $labels = $this->gemini_text_models_for_ui();
            echo '<select name="' . esc_attr( $this->option_name() . '[model]' ) . '">';
            foreach ( $models as $m ) {
                $m = (string) $m;
                $label = isset( $labels[ $m ] ) ? $labels[ $m ] : $m;
                echo '<option value="' . esc_attr( $m ) . '"' . selected( $model, $m, false ) . '>' . esc_html( $label ) . '</option>';
            }
            echo '</select>';
        }

        public function render_field_image_generation_model() {
            $opts   = $this->options();
            $model  = isset( $opts['image_generation_model'] ) ? (string) $opts['image_generation_model'] : 'gemini-3.1-flash-image';
            $model  = $this->sanitize_image_generation_model( $model );
            $models = $this->image_generation_models_for_ui();

            echo '<select name="' . esc_attr( $this->option_name() . '[image_generation_model]' ) . '">';
            foreach ( $models as $value => $label ) {
                echo '<option value="' . esc_attr( $value ) . '"' . selected( $model, $value, false ) . '>' . esc_html( $label ) . '</option>';
            }
            echo '</select>';
            echo '<p class="description">' . esc_html__( 'Used for direct Gemini image requests and as a fallback when WordPress AI Connectors do not supply an image. The image model under AI models is used when a connector handles the request.', 'yamandu-native-ai-content-creator' ) . '</p>';
        }

        public function render_field_generate_fields() {
            $opts   = $this->options();
            $fields = $this->free_supported_fields();
            echo '<fieldset class="yamandu-option-list">';
            foreach ( $fields as $field => $label ) {
                $key     = 'generate_' . $field;
                $checked = ! empty( $opts[ $key ] );
                echo '<label>';
                echo '<input type="checkbox" name="' . esc_attr( $this->option_name() . '[' . $key . ']' ) . '" value="1"' . checked( $checked, true, false ) . ' />';
                echo ' ' . esc_html( $label );
                echo '</label>';
            }
            echo '</fieldset>';
        }

        public function render_field_overwrite_generate() {
            $opts    = $this->options();
            $checked = ! empty( $opts['overwrite_generate'] );
            echo '<label class="yamandu-checkbox-label">';
            echo '<input type="checkbox" name="' . esc_attr( $this->option_name() . '[overwrite_generate]' ) . '" value="1"' . checked( $checked, true, false ) . ' />';
            echo ' ' . esc_html__( 'Allow AI buttons to overwrite existing eligible fields. Regenerate actions always overwrite eligible fields.', 'yamandu-native-ai-content-creator' );
            echo '</label>';
        }

        public function render_field_enable_third_party_requests() {
            $opts    = $this->options();
            $checked = ! empty( $opts['enable_third_party_requests'] );
            echo '<label class="yamandu-checkbox-label">';
            echo '<input type="checkbox" name="' . esc_attr( $this->option_name() . '[enable_third_party_requests]' ) . '" value="1"' . checked( $checked, true, false ) . ' />';
            echo ' ' . esc_html__( 'I understand that selected images, text prompts and related metadata may be sent to configured third-party AI services and I want to enable these requests.', 'yamandu-native-ai-content-creator' );
            echo '</label>';
            echo '<p class="description">' . esc_html__( 'Required for API validation and AI generation.', 'yamandu-native-ai-content-creator' ) . '</p>';
        }

        public function render_field_delete_data_on_uninstall() {
            $opts    = $this->options();
            $checked = ! empty( $opts['delete_data_on_uninstall'] );
            echo '<label class="yamandu-checkbox-label">';
            echo '<input type="checkbox" name="' . esc_attr( $this->option_name() . '[delete_data_on_uninstall]' ) . '" value="1"' . checked( $checked, true, false ) . ' />';
            echo ' ' . esc_html__( 'Delete free plugin settings and cached plugin data when the plugin is uninstalled.', 'yamandu-native-ai-content-creator' );
            echo '</label>';
            echo '<p class="description">' . esc_html__( 'Disabled by default. When unchecked, uninstall preserves the free plugin data.', 'yamandu-native-ai-content-creator' ) . '</p>';
        }

        private function connector_mode() {
            if ( is_object( $this->ai_gateway ) && method_exists( $this->ai_gateway, 'is_connector_environment' ) ) {
                return $this->ai_gateway->is_connector_environment();
            }

            return is_object( $this->ai_gateway ) && method_exists( $this->ai_gateway, 'is_connector_mode' ) && $this->ai_gateway->is_connector_mode();
        }

        private function connector_model_preference_keys() {
            return array(
                'yamandu_text_model_preference',
                'yamandu_title_model_preference',
                'yamandu_excerpt_model_preference',
                'yamandu_image_metadata_model_preference',
                'yamandu_image_generation_model_preference',
            );
        }

        private function model_task_from_key( $key ) {
            $key = sanitize_key( (string) $key );
            if ( $key === 'yamandu_title_model_preference' ) {
                return 'title';
            }
            if ( $key === 'yamandu_excerpt_model_preference' ) {
                return 'excerpt';
            }
            if ( $key === 'yamandu_image_metadata_model_preference' ) {
                return 'image_metadata';
            }
            if ( $key === 'yamandu_image_generation_model_preference' ) {
                return 'image_generation';
            }
            return 'text';
        }

        private function free_supported_fields() {
            return array(
                'title' => __( 'Title', 'yamandu-native-ai-content-creator' ),
                'alt'   => __( 'Alt text', 'yamandu-native-ai-content-creator' ),
            );
        }

        private function option_name() {
            if ( is_object( $this->core ) && method_exists( $this->core, 'option_name' ) ) {
                return (string) $this->core->option_name();
            }
            return 'yamandu_options';
        }

        private function defaults() {
            if ( is_object( $this->core ) && method_exists( $this->core, 'defaults' ) ) {
                $d = $this->core->defaults();
                return is_array( $d ) ? $d : array();
            }
            return array();
        }

        private function options() {
            if ( is_object( $this->core ) && method_exists( $this->core, 'options' ) ) {
                $o = $this->core->options();
                return is_array( $o ) ? $o : array();
            }
            $o = get_option( $this->option_name(), array() );
            return is_array( $o ) ? $o : array();
        }

        private function sanitize_model( $model ) {
            $model = is_string( $model ) ? trim( $model ) : '';
            if ( is_object( $this->utils ) && method_exists( $this->utils, 'sanitize_model' ) ) {
                return $this->utils->sanitize_model( $model );
            }
            return preg_replace( '/[^a-zA-Z0-9._:-]/', '', $model );
        }

        private function gemini_text_models_for_ui() {
            return array(
                'gemini-4-neon' => __( 'Gemini 4 Neon', 'yamandu-native-ai-content-creator' ),
                'gemini-4-carbon' => __( 'Gemini 4 Carbon', 'yamandu-native-ai-content-creator' ),
                'gemini-4-hydrogen' => __( 'Gemini 4 Hydrogen', 'yamandu-native-ai-content-creator' ),
                'gemini-3.8-flash' => __( 'Gemini 3.8 Flash', 'yamandu-native-ai-content-creator' ),
                'gemini-3.6-flash' => __( 'Gemini 3.6 Flash', 'yamandu-native-ai-content-creator' ),
                'gemini-3.5-flash-lite' => __( 'Gemini 3.5 Flash-Lite', 'yamandu-native-ai-content-creator' ),
                'gemini-3.1-flash-lite' => __( 'Gemini 3.1 Flash-Lite', 'yamandu-native-ai-content-creator' ),
                'gemini-3.1-pro-preview' => __( 'Gemini 3.1 Pro Preview', 'yamandu-native-ai-content-creator' ),
                'gemini-3-flash-preview' => __( 'Gemini 3 Flash Preview', 'yamandu-native-ai-content-creator' ),
            );
        }

        private function image_generation_models_for_ui() {
            return array(
                'gemini-nano-banana-3'        => __( 'Nano Banana 3', 'yamandu-native-ai-content-creator' ),
                'gemini-nano-banana-2.1'      => __( 'Gemini Nano Banana 2.1', 'yamandu-native-ai-content-creator' ),
                'gemini-3.1-flash-image'      => __( 'Gemini 3.1 Flash Image (Nano Banana 2)', 'yamandu-native-ai-content-creator' ),
                'gemini-3.1-flash-lite-image' => __( 'Gemini 3.1 Flash-Lite Image (Nano Banana 2 Lite)', 'yamandu-native-ai-content-creator' ),
                'gemini-3-pro-image'           => __( 'Gemini 3 Pro Image (Nano Banana Pro)', 'yamandu-native-ai-content-creator' ),
                'gemini-2.5-flash-image'       => __( 'Gemini 2.5 Flash Image (Nano Banana)', 'yamandu-native-ai-content-creator' ),
            );
        }

        private function sanitize_image_generation_model( $model ) {
            $model  = $this->sanitize_model( $model );
            $models = $this->image_generation_models_for_ui();
            if ( isset( $models[ $model ] ) ) {
                return $model;
            }
            return 'gemini-3.1-flash-image';
        }

        private function to01( $value ) {
            if ( is_object( $this->utils ) && method_exists( $this->utils, 'to_bool' ) ) {
                return $this->utils->to_bool( $value ) ? 1 : 0;
            }
            if ( is_string( $value ) ) {
                $v = strtolower( trim( $value ) );
                return in_array( $v, array( '1', 'true', 'yes', 'on' ), true ) ? 1 : 0;
            }
            return (int) ( (bool) $value );
        }

        private function hash_api_key( $api_key ) {
            $api_key = trim( (string) $api_key );
            if ( $api_key === '' ) {
                return '';
            }
            $salt = function_exists( 'wp_salt' ) ? (string) wp_salt( 'auth' ) : ( defined( 'AUTH_SALT' ) ? (string) AUTH_SALT : '' );
            return hash_hmac( 'sha256', $api_key, $salt );
        }

        private function get_models_for_ui( $opts ) {
            $api_key  = isset( $opts['api_key'] ) ? trim( (string) $opts['api_key'] ) : '';
            $fallback = array_keys( $this->gemini_text_models_for_ui() );
            if ( empty( $opts['enable_third_party_requests'] ) ) {
                return $fallback;
            }
            if ( ! is_object( $this->api_client ) || ! method_exists( $this->api_client, 'get_available_gemini_models' ) ) {
                return $fallback;
            }
            $models = $this->api_client->get_available_gemini_models( false, $api_key );
            if ( is_wp_error( $models ) || ! is_array( $models ) || empty( $models ) ) {
                return $fallback;
            }
            $models = array_values( array_unique( array_filter( array_map( 'strval', $models ) ) ) );
            if ( empty( $models ) ) {
                return $fallback;
            }
            $models = array_values( array_unique( array_filter( array_map( array( $this, 'sanitize_model' ), $models ) ) ) );
            if ( empty( $models ) ) {
                return $fallback;
            }
            $priority = array_keys( $this->gemini_text_models_for_ui() );
            $ordered = array();
            $used    = array();
            foreach ( $priority as $p ) {
                foreach ( $models as $m ) {
                    if ( $m === $p && empty( $used[ $m ] ) ) {
                        $ordered[]  = $m;
                        $used[ $m ] = 1;
                        break;
                    }
                }
            }
            $rest = array();
            foreach ( $models as $m ) {
                if ( empty( $used[ $m ] ) ) {
                    $rest[] = $m;
                }
            }
            sort( $rest, SORT_STRING );
            return array_merge( $ordered, $rest );
        }
    }
}
