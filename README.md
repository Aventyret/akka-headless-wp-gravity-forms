# Akka Headless WP Gravity Forms

This plugin enables Gravity Forms in an Akka headless WordPress setup (`akka-headless-wp` + Next.js frontend).

Both `akka-headless-wp` and `gravityforms` must be installed and active.

## Installation

Add this repository to your `composer.json`:

```json
  "repositories": [
    {
      "type": "vcs",
      "url": "https://github.com/Aventyret/akka-headless-wp-gravity-forms.git"
    }
  ]
```

Install the plugin:

```bash
composer require aventyret/akka-headless-wp-gravity-forms
```

Activate the plugin in WordPress Admin.

## How It Works

1. **Block Editor (`gravityforms/form`)**: Allows the native Gravity Forms block in Gutenberg (`akka_allowed_blocks`). Inside WordPress Admin, editors select and preview forms using Gravity Forms' built-in block UI.
2. **Headless Rendering**: During headless REST requests (`\Akka\Utils::is_headless()`), both the `gravityforms/form` block and `[gravityform]` / `[gravityforms]` shortcodes are intercepted before Gravity Forms outputs legacy HTML/jQuery scripts. Instead, they render an Akka component placeholder:
   ```html
   <div data-akka-component="GravityForm" data-akka-props="..."></div>
   ```
   The `data-akka-props` payload contains normalized, public form metadata and field definitions suitable for rendering with React in the frontend application.
3. **Cache Invalidations**: Saving, trashing, restoring, activating, or deactivating a form in Gravity Forms automatically triggers `\Akka\Utils::flush_frontend_cache()`.

## REST API Endpoints

All endpoints are registered under `AKKA_API_BASE` (`/wp-json/akka/v2`):

### `GET /wp-json/akka/v2/gf/forms/{form_id}`
Returns normalized form props for a single active form.
- **Permission**: `Akka\Router::require_proxy_header_or_editor`

### `POST /wp-json/akka/v2/gf/forms/{form_id}/submissions`
*(Alias: `POST /wp-json/akka/v2/gf/submit/{form_id}`)*

Submits form values via `\GFAPI::submit_form()`.
- **Permission**: `Akka\Router::can_post_content` (requires the internal proxy header `AKKA_WWW_PROXY_HEADER_NAME` / `AKKA_WWW_PROXY_HEADER_SECRET`).
- **Request body (JSON)**:
  ```json
  {
    "input_values": {
      "input_2": "user@example.com",
      "input_5_1": true
    },
    "field_values": {}
  }
  ```
  *(Top-level `input_*` keys are also accepted directly in the JSON body. Boolean `true`/`false` values on checkbox inputs are automatically mapped to the corresponding Gravity Forms choice value.)*
- **Response (`200 OK` on valid submission, `422 Unprocessable Entity` on validation error)**:
  ```json
  {
    "is_valid": true,
    "page_number": 0,
    "source_page_number": 1,
    "confirmation_type": "message",
    "confirmation_message": "<div id=\"gform_confirmation_wrapper_3\">...</div>"
  }
  ```
  When `is_valid` is `false`:
  ```json
  {
    "is_valid": false,
    "page_number": 1,
    "source_page_number": 1,
    "validation_messages": {
      "2": "Fältet är obligatoriskt."
    }
  }
  ```

## Filters

- `akka_gf_allowed_post_types` (`array|null`): Restrict which post types allow the `gravityforms/form` block (defaults to `null`, allowing all post types).
- `akka_gf_component_name` (`string`, `$form_id`, `$attributes`): Customize the frontend Akka component name (defaults to `'GravityForm'`).
- `akka_gf_form_props` (`array $props`, `array $form`, `array $block_attributes`): Modify the normalized props passed to the frontend component.
- `akka_gf_submission_response` (`array $response`, `array $result`, `array $form`, `WP_REST_Request $request`): Modify the REST submission response returned to the frontend.

## Supported Features & Current Limitations

### Supported
- Standard input fields: `text`, `email`, `phone`, `textarea`, `number`, `website`, `hidden`
- Choice fields: `select`, `radio`, `checkbox` (including HTML links in labels/choices for GDPR consent)
- Composite `name` fields (renders active/non-hidden sub-inputs such as first name and last name, including custom sub-labels)
- Presentational fields: `html`, `section`
- Prepopulated field values via block/shortcode `fieldValues`
- Field-level validation and error messages via `GFAPI::submit_form()`
- Confirmations (`message`, `page`, and `redirect` with internal WordPress URLs rewritten to frontend paths) and notifications

### Current Limitations (Not Yet Supported)
- **Conditional Logic**: Field, section, button, or confirmation conditional logic rules are not evaluated in the headless frontend.
- **Multi-Page Forms & Save and Continue**: Multi-step/paginated forms (`page` fields) and resume tokens are not currently supported.
- **File Uploads**: `fileupload` fields (single and multi-file uploads) are not supported through the JSON submission endpoint.
- **Pricing, Product & Payment Add-ons**: Product, quantity, shipping, total, coupon, and payment gateway fields are not supported.
- **Advanced / Script-Dependent Fields**: Fields requiring Gravity Forms' frontend jQuery scripts (e.g., complex `address`, `datepicker` popups, `time`, `list` repeater fields, `signature`, `captcha` / reCAPTCHA / Turnstile, `post_*` creation fields) are not supported out of the box.
- **Editor Preview via Frontend (`AkkaServerSideRender`)**: In the block editor, the block uses Gravity Forms' native WordPress preview rather than rendering through the Next.js `/api/editor/component` endpoint.
