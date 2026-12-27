# Decoding stored data

**Always use `Helper::decode_stored_value()`.** Do not call `unserialize()` or `maybe_unserialize()` on a value that came from the database, a request, or another plugin.

```php
use NotificationX\Core\Helper;

$data = Helper::decode_stored_value( $row['data'] );
if ( ! is_array( $data ) ) {
    $data = array();
}
```

## What you get back

| Stored value | Result |
| --- | --- |
| Plain text, numbers, booleans, `null` | The same value |
| Serialized text, number or array | The decoded value, as `maybe_unserialize()` gives it |
| Damaged serialized text | `false`, as `maybe_unserialize()` gives it |
| A date object | Its text, `Y-m-d H:i:s`, without the timezone |
| Any other object, at any depth | `null`; the rest of the array is kept |
| An array that contains itself, or repeats itself so often that it holds more items than its text has bytes | `null` |

It decodes one level only: text inside a decoded array stays text.

## Saving

Entries and notifications hold plain values only. `Database::serialize_data()` runs on every insert and update of the plugin's tables and passes `data` through `Helper::plain_value()`, so a source needs no code of its own for this. If your source reads a value from another plugin's object, save the text or number you need, not the object.

Entries saved by earlier versions need no migration: `Database::unserialize_data()` reduces them to plain values when they are read.

## Source
- [../../includes/Core/Helper.php](../../includes/Core/Helper.php)
- [../../includes/Core/Database.php](../../includes/Core/Database.php)

Tests: [tests/test-decode-stored-value.php](../../tests/test-decode-stored-value.php), [tests/test-form-entry-data.php](../../tests/test-form-entry-data.php), [tests/test-plain-entry-data.php](../../tests/test-plain-entry-data.php).
