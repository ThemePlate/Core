# Upgrade guide

## From 2.x to 3.0

> Draft: this section is incomplete until v3.0.0 is tagged.

### Requirements

- PHP 8.2 or later, with the `json` extension, which PHP 8 always includes.
- WordPress 6.5 or later.
- For maintainers only (require-dev): `themeplate/tester` `^3`.

### Behaviour changes

#### Lookup fields answer only signed requests and respect post visibility

- Affects: code that calls the lookup AJAX actions `themeplate_type_posts`,
  `themeplate_type_users` or `themeplate_type_terms` itself, such as custom JavaScript, and
  sites whose lookup fields list other users' posts.
- If not migrated: a request that does not send the field's options and signature exactly
  as the field printed them gets a 403 response with the body `-1`. Responses also change
  for requests that do send them:
  - Query arguments come only from the field's configured options. The request supplies
    only `search`, `ids__in` and the page number `_page[paged]`; other `options` or
    `_page` values it sends no longer reach the query.
  - `ids__in` narrows the configured lookup instead of replacing it. An `ids__in` with no
    valid ID returns no results.
  - Post lookups list another user's private posts only to users who can read private
    posts of that type, and another user's other non-public posts, such as drafts and
    pending posts, only to users who can edit other users' posts of that type. Posts of
    post types that are not registered are left out.
  - For users who cannot list users, a user lookup searches only the ID, login, nicename
    and display name, not the email or website, unless the field's `search_columns`
    names at least one column `WP_User_Query` accepts.
- Migrate: send the `data-options` and `data-signature` attribute values of the field's
  `.select2-options` element unchanged, as `options` and `signature`, from the session of
  the user the field was rendered for: the signature is bound to that user. Read them as
  raw attributes: jQuery's `.data()` parses the options into an object, which the action
  rejects.

  ```js
  // 2.x
  options: $options.data( 'options' ),
  // 3.0
  options: $options.attr( 'data-options' ),
  signature: $options.attr( 'data-signature' ),
  ```

  Change what a lookup lists through the field's options, not the request.

- Also in: v2.19.0

#### Zero and false values are saved

- Affects: sites with group, repeatable or multiple-value fields, such as a multiple select
  or a checklist, and select fields with an option keyed `0`.
- If not migrated: nothing fails. The save cleanup, `BoxHelper::prepare_save()`, keeps
  entries of `0`, `'0'`, `0.0` and `false` nested inside a submitted group, repeatable or
  multiple-value value, with their type, instead of removing them; blank entries (`null`,
  `''`, empty lists) are still removed. A repeatable group row whose only filled value is
  a zero is saved instead of dropped. Whether a zero placed directly in a field's
  top-level value is kept depends on the package that saves the field. A select whose
  option keys include `0` but are not exactly `0`, `1`, `2`, ... in order, such as
  `array( 5 => 'Five', 0 => 'Zero' )`, renders a stored zero as chosen; any other select
  renders a stored zero as before. A group sub-field default of `0` or `'0'` is kept.
  Values that earlier saves removed are not restored.
- Migrate: no code change.
- Also in: v2.19.0

### Deprecations

#### `TypeField::get_posts()`, `get_users()` and `get_terms()`

- Affects: code that calls these methods, and code that names them in `remove_action()` or
  `has_action()`.
- If not migrated: nothing changes in 3.x. They keep working, with no runtime notice, and
  are removed in 4.0. Their docblocks mark them `@deprecated`, for tools that read it.
- Migrate: call `ThemePlate\Core\Helper\TypeHelper::get_posts()`, `get_users()` or
  `get_terms()` instead:

  ```php
  // 2.x
  TypeField::get_posts();
  // 3.0
  TypeHelper::get_posts();
  ```

  A `TypeField` subclass that overrides `get_action_name()` passes its action name, as
  the deprecated methods do: `TypeHelper::get_posts( static::get_action_name( 'post' ) );`.

  Through 3.x, lookup fields still hook the `TypeField` methods on the
  `wp_ajax_themeplate_type_posts`, `wp_ajax_themeplate_type_users` and
  `wp_ajax_themeplate_type_terms` actions, so `remove_action()` calls that name them keep
  working. 4.0 removes them and hooks the `TypeHelper` methods instead: change those calls
  when you move to 4.0.
