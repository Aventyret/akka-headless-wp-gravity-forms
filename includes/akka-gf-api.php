<?php
namespace Akka;

class GravityFormsApi
{
    public static function allowed_blocks($blocks)
    {
        if (!class_exists('\GFAPI')) {
            return $blocks;
        }

        $allowed_post_types = apply_filters('akka_gf_allowed_post_types', null);
        if (is_array($allowed_post_types) && !in_array(get_post_type(), $allowed_post_types, true)) {
            return $blocks;
        }

        return Blocks::add_allowed_blocks($blocks, ['gravityforms/form']);
    }

    public static function pre_render_block($pre_render, $parsed_block)
    {
        if (!Utils::is_headless() || !class_exists('\GFAPI')) {
            return $pre_render;
        }

        if (($parsed_block['blockName'] ?? null) !== 'gravityforms/form') {
            return $pre_render;
        }

        $attrs = isset($parsed_block['attrs']) && is_array($parsed_block['attrs']) ? $parsed_block['attrs'] : [];

        return self::render_form_component($attrs);
    }

    public static function pre_do_shortcode_tag($output, $tag, $attr)
    {
        if (!Utils::is_headless() || !class_exists('\GFAPI')) {
            return $output;
        }

        if (!in_array($tag, ['gravityform', 'gravityforms'], true)) {
            return $output;
        }

        if (!is_array($attr)) {
            $attr = [];
        }

        if (!empty($attr['action']) && $attr['action'] !== 'form') {
            return $output;
        }

        $block_attrs = [
            'formId' => $attr['id'] ?? ($attr['formId'] ?? null),
            'title' => isset($attr['title']) ? self::parse_bool($attr['title'], true) : true,
            'description' => isset($attr['description']) ? self::parse_bool($attr['description'], true) : true,
            'ajax' => isset($attr['ajax']) ? self::parse_bool($attr['ajax'], false) : false,
            'tabindex' => isset($attr['tabindex']) ? (int) $attr['tabindex'] : 0,
            'fieldValues' => $attr['field_values'] ?? ($attr['fieldValues'] ?? ''),
        ];

        return self::render_form_component($block_attrs);
    }

    public static function render_form_component($attributes = [])
    {
        $form_id = isset($attributes['formId']) ? absint($attributes['formId']) : 0;
        if (!$form_id) {
            return '';
        }

        $props = self::get_form_props($form_id, $attributes);
        if (!$props) {
            return '';
        }

        $component_name = apply_filters('akka_gf_component_name', 'GravityForm', $form_id, $attributes);

        return '<div data-akka-component="' .
            esc_attr($component_name) .
            '" data-akka-props="' .
            rawurlencode(wp_json_encode($props)) .
            '"></div>';
    }

    public static function get_form_props($form_id, $block_attributes = [])
    {
        if (!class_exists('\GFAPI') || !$form_id) {
            return null;
        }

        $form = \GFAPI::get_form((int) $form_id);
        if (!$form || is_wp_error($form) || empty($form['is_active']) || !empty($form['is_trash'])) {
            return null;
        }

        $show_title = isset($block_attributes['title']) ? self::parse_bool($block_attributes['title'], true) : true;
        $show_description = isset($block_attributes['description'])
            ? self::parse_bool($block_attributes['description'], true)
            : true;
        $field_values = self::parse_field_values($block_attributes['fieldValues'] ?? '');

        $fields = [];
        if (!empty($form['fields']) && is_array($form['fields'])) {
            foreach ($form['fields'] as $field) {
                $mapped_field = self::map_field($field, $form, $field_values);
                if ($mapped_field) {
                    $fields[] = $mapped_field;
                }
            }
        }

        $button_text = !empty($form['button']['text']) ? $form['button']['text'] : __('Submit', 'gravityforms');

        $props = [
            'formId' => (int) $form['id'],
            'title' => $show_title && !empty($form['title']) ? $form['title'] : null,
            'description' => $show_description && !empty($form['description']) ? $form['description'] : null,
            'button' => [
                'type' => $form['button']['type'] ?? 'text',
                'text' => $button_text,
            ],
            'labelPlacement' => $form['labelPlacement'] ?? 'top_label',
            'descriptionPlacement' => $form['descriptionPlacement'] ?? 'below',
            'subLabelPlacement' => $form['subLabelPlacement'] ?? 'below',
            'requiredIndicator' => $form['requiredIndicator'] ?? 'asterisk',
            'customRequiredIndicator' => $form['customRequiredIndicator'] ?? '',
            'cssClass' => $form['cssClass'] ?? '',
            'enableHoneypot' => !empty($form['enableHoneypot']),
            'fieldValues' => !empty($field_values) ? $field_values : null,
            'fields' => $fields,
        ];

        return apply_filters('akka_gf_form_props', $props, $form, $block_attributes);
    }

    public static function get_form($request)
    {
        $form_id = absint(Utils::get_route_param($request, 'form_id'));
        if (!$form_id) {
            return new \WP_REST_Response(['message' => 'Missing form id'], 400);
        }

        $props = self::get_form_props($form_id);
        if (!$props) {
            return new \WP_REST_Response(['message' => 'Form not found'], 404);
        }

        return $props;
    }

    public static function submit_form($request)
    {
        if (!class_exists('\GFAPI')) {
            return new \WP_REST_Response(['is_valid' => false, 'message' => 'Gravity Forms is not active'], 500);
        }

        $form_id = absint(Utils::get_route_param($request, 'form_id'));
        if (!$form_id) {
            $body = $request->get_json_params();
            $form_id = isset($body['form_id']) ? absint($body['form_id']) : (isset($body['formId']) ? absint($body['formId']) : 0);
        }

        if (!$form_id) {
            return new \WP_REST_Response(['is_valid' => false, 'message' => 'Missing form id'], 400);
        }

        $form = \GFAPI::get_form($form_id);
        if (!$form || is_wp_error($form) || empty($form['is_active']) || !empty($form['is_trash'])) {
            return new \WP_REST_Response(['is_valid' => false, 'message' => 'Form not found'], 404);
        }

        $params = $request->get_json_params();
        if (empty($params) || !is_array($params)) {
            $params = $request->get_body_params();
        }
        if (!is_array($params)) {
            $params = [];
        }

        $field_values = isset($params['field_values']) && is_array($params['field_values'])
            ? $params['field_values']
            : (isset($params['fieldValues']) && is_array($params['fieldValues']) ? $params['fieldValues'] : []);
        $target_page = isset($params['target_page']) ? absint($params['target_page']) : 0;
        $source_page = isset($params['source_page']) ? absint($params['source_page']) : 1;

        if (isset($params['input_values']) && is_array($params['input_values'])) {
            $raw_input_values = $params['input_values'];
        } else {
            $raw_input_values = $params;
            unset(
                $raw_input_values['field_values'],
                $raw_input_values['fieldValues'],
                $raw_input_values['target_page'],
                $raw_input_values['source_page'],
                $raw_input_values['form_id'],
                $raw_input_values['formId']
            );
        }

        $input_values = self::normalize_input_values($form, $raw_input_values);

        // Reset global $_POST before GFAPI::submit_form hydrates it so previous requests or extra keys don't collide
        $previous_post = $_POST ?? [];
        $_POST = [];

        try {
            $result = \GFAPI::submit_form($form_id, $input_values, $field_values, $target_page, $source_page);
        } finally {
            $_POST = $previous_post;
        }

        if (is_wp_error($result)) {
            return new \WP_REST_Response(
                [
                    'is_valid' => false,
                    'code' => $result->get_error_code(),
                    'message' => $result->get_error_message(),
                ],
                400
            );
        }

        $is_valid = !empty($result['is_valid']);
        $response = [
            'is_valid' => $is_valid,
            'page_number' => isset($result['page_number']) ? (int) $result['page_number'] : 0,
            'source_page_number' => isset($result['source_page_number']) ? (int) $result['source_page_number'] : 1,
        ];

        if ($is_valid) {
            $confirmation_type = $result['confirmation_type'] ?? 'message';
            $confirmation_message =
                isset($result['confirmation_message']) && is_string($result['confirmation_message'])
                    ? Utils::replace_hrefs($result['confirmation_message'])
                    : '';
            $confirmation_redirect = !empty($result['confirmation_redirect'])
                ? Utils::parse_url($result['confirmation_redirect'])
                : null;

            $response['confirmation_type'] = $confirmation_type;
            $response['confirmation_message'] = $confirmation_message;
            if ($confirmation_redirect) {
                $response['confirmation_redirect'] = $confirmation_redirect;
            }
        } else {
            $validation_messages = isset($result['validation_messages']) && is_array($result['validation_messages'])
                ? $result['validation_messages']
                : [];
            $response['validation_messages'] = $validation_messages;
        }

        $response = apply_filters('akka_gf_submission_response', $response, $result, $form, $request);

        return new \WP_REST_Response($response, $is_valid ? 200 : 422);
    }

    private static function map_field($field, $form, $field_values = [])
    {
        if (!is_object($field)) {
            return null;
        }

        $visibility = $field->visibility ?? 'visible';
        if ($visibility === 'administrative') {
            return null;
        }

        if ($field->type === 'page') {
            return null;
        }

        $input_type = !empty($field->inputType) ? $field->inputType : $field->type;

        $default_value = $field->defaultValue ?? '';
        if (!empty($field->allowsPrepopulate) && !empty($field->inputName) && isset($field_values[$field->inputName])) {
            $default_value = $field_values[$field->inputName];
        }

        $choices = null;
        if (!empty($field->choices) && is_array($field->choices)) {
            $choices = array_values(
                array_map(function ($choice) {
                    $raw_text = $choice['text'] ?? '';
                    $raw_value = isset($choice['value']) && $choice['value'] !== '' ? $choice['value'] : $raw_text;
                    return [
                        'text' => Utils::replace_hrefs($raw_text),
                        'value' => $raw_value,
                        'isSelected' => !empty($choice['isSelected']),
                    ];
                }, $field->choices)
            );
        }

        $inputs = null;
        if (!empty($field->inputs) && is_array($field->inputs)) {
            $mapped_inputs = [];
            foreach ($field->inputs as $index => $input) {
                if (!empty($input['isHidden'])) {
                    continue;
                }
                $input_id = (string) ($input['id'] ?? '');
                $label = !empty($input['customLabel']) ? $input['customLabel'] : ($input['label'] ?? '');
                $input_default = $input['defaultValue'] ?? '';
                if (
                    !empty($field->allowsPrepopulate) &&
                    !empty($input['name']) &&
                    isset($field_values[$input['name']])
                ) {
                    $input_default = $field_values[$input['name']];
                }

                $mapped_input = [
                    'id' => $input_id,
                    'name' => 'input_' . str_replace('.', '_', $input_id),
                    'label' => Utils::replace_hrefs($label),
                    'placeholder' => $input['placeholder'] ?? '',
                    'defaultValue' => $input_default,
                    'autocompleteAttribute' => $input['autocompleteAttribute'] ?? '',
                ];

                if ($input_type === 'checkbox' && isset($choices[$index])) {
                    $mapped_input['value'] = $choices[$index]['value'];
                    $mapped_input['isSelected'] = $choices[$index]['isSelected'];
                }

                $mapped_inputs[] = $mapped_input;
            }
            if (!empty($mapped_inputs)) {
                $inputs = $mapped_inputs;
            }
        }

        return [
            'id' => (int) $field->id,
            'name' => 'input_' . (int) $field->id,
            'type' => $field->type,
            'inputType' => $input_type,
            'label' => $field->label ?? '',
            'labelPlacement' => !empty($field->labelPlacement)
                ? $field->labelPlacement
                : ($form['labelPlacement'] ?? 'top_label'),
            'subLabelPlacement' => !empty($field->subLabelPlacement)
                ? $field->subLabelPlacement
                : ($form['subLabelPlacement'] ?? 'below'),
            'description' => !empty($field->description) ? Utils::replace_hrefs($field->description) : '',
            'descriptionPlacement' => !empty($field->descriptionPlacement)
                ? $field->descriptionPlacement
                : ($form['descriptionPlacement'] ?? 'below'),
            'placeholder' => $field->placeholder ?? '',
            'isRequired' => !empty($field->isRequired),
            'errorMessage' => $field->errorMessage ?? '',
            'defaultValue' => $default_value,
            'maxLength' => !empty($field->maxLength) ? (int) $field->maxLength : null,
            'size' => $field->size ?? 'medium',
            'cssClass' => $field->cssClass ?? '',
            'visibility' => $visibility,
            'autocompleteAttribute' => !empty($field->enableAutocomplete) ? ($field->autocompleteAttribute ?? '') : '',
            'content' =>
                $field->type === 'html' && !empty($field->content) ? Utils::replace_hrefs($field->content) : null,
            'choices' => $choices,
            'inputs' => $inputs,
        ];
    }

    private static function normalize_input_values($form, $raw_input_values)
    {
        $normalized = [];

        foreach ($raw_input_values as $key => $value) {
            $norm_key = str_replace('.', '_', (string) $key);
            if (!str_starts_with($norm_key, 'input_') && preg_match('/^\d+(_\d+)?$/', $norm_key)) {
                $norm_key = 'input_' . $norm_key;
            }
            $normalized[$norm_key] = $value;
        }

        if (empty($form['fields']) || !is_array($form['fields'])) {
            return $normalized;
        }

        // Map boolean checkbox values (e.g. from react-hook-form) to their Gravity Forms choice value
        foreach ($form['fields'] as $field) {
            $input_type = !empty($field->inputType) ? $field->inputType : $field->type;
            if ($input_type !== 'checkbox' || empty($field->inputs) || !is_array($field->inputs)) {
                continue;
            }

            $choices = is_array($field->choices) ? array_values($field->choices) : [];
            $field_key = 'input_' . (int) $field->id;

            // If a single-choice checkbox was submitted under input_{id} instead of input_{id}_1
            if (array_key_exists($field_key, $normalized) && count($field->inputs) === 1) {
                $first_input_id = str_replace('.', '_', (string) $field->inputs[0]['id']);
                $sub_key = 'input_' . $first_input_id;
                if (!array_key_exists($sub_key, $normalized)) {
                    $normalized[$sub_key] = $normalized[$field_key];
                }
                unset($normalized[$field_key]);
            }

            foreach ($field->inputs as $index => $input) {
                $sub_key = 'input_' . str_replace('.', '_', (string) ($input['id'] ?? ''));
                if (!array_key_exists($sub_key, $normalized)) {
                    continue;
                }

                $submitted = $normalized[$sub_key];
                $choice = $choices[$index] ?? null;
                $choice_value = $choice
                    ? (isset($choice['value']) && $choice['value'] !== '' ? $choice['value'] : ($choice['text'] ?? '1'))
                    : '1';

                if ($submitted === true || $submitted === 'true' || $submitted === 1 || $submitted === '1') {
                    $normalized[$sub_key] = $choice_value;
                } elseif ($submitted === false || $submitted === 'false' || $submitted === null || $submitted === '') {
                    unset($normalized[$sub_key]);
                }
            }
        }

        return $normalized;
    }

    private static function parse_field_values($field_values)
    {
        if (empty($field_values)) {
            return [];
        }
        if (is_array($field_values)) {
            return $field_values;
        }
        $decoded = htmlspecialchars_decode((string) $field_values);
        $decoded = str_replace(['&#038;', '&#091;', '&#093;'], ['&', '[', ']'], $decoded);
        parse_str($decoded, $parsed);
        return is_array($parsed) ? stripslashes_deep($parsed) : [];
    }

    private static function parse_bool($value, $default = true)
    {
        if (is_bool($value)) {
            return $value;
        }
        if (is_string($value)) {
            $lower = strtolower(trim($value));
            if (in_array($lower, ['false', '0', 'no', 'off'], true)) {
                return false;
            }
            if (in_array($lower, ['true', '1', 'yes', 'on'], true)) {
                return true;
            }
        }
        return $default;
    }
}
