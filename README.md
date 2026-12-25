# JSON Page

Returns the records rendered on a TYPO3 v14 page as JSON, together with the page layout, how the records are nested on the page, and a JSON Schema.

Requesting the page type renders the normal page (type 0) internally. While it renders, event listeners collect the fields rendered with `f:render.text`, and which records are rendered inside each other.

## Installation

Requires TYPO3 v14.3.10 or later.

1. Install the extension.
2. Add the site set `mabolek/json-page` to your site.
3. Flush all caches.

## Usage

| URL | Returns |
| --- | --- |
| `/my-page?type=1766580` | The data |
| `/my-page?type=1766581` | JSON Schema for the data of this page |

```json
{
    "$schema": "https://example.com/my-page?type=1766581",
    "page": {
        "uid": 1,
        "url": "https://example.com/my-page",
        "language": "en-US",
        "title": "Welcome"
    },
    "records": {
        "pages": {
            "1": {"uid": 1, "_type": "1", "title": "Welcome"}
        },
        "tt_content": {
            "5": {"uid": 5, "_type": "text", "header": "News", "bodytext": "<p>Hello</p>"}
        }
    },
    "layout": {
        "identifier": "pagets__Default",
        "title": "Two columns",
        "contentAreas": [
            {
                "identifier": "main",
                "name": "Main",
                "colPos": 0,
                "row": 1,
                "column": 1,
                "rowSpan": 1,
                "columnSpan": 1,
                "records": [{"table": "tt_content", "uid": 5}]
            }
        ]
    },
    "structure": [
        {
            "table": "pages",
            "uid": 1,
            "type": "1",
            "fields": ["title"],
            "children": [
                {
                    "table": "tt_content",
                    "uid": 5,
                    "type": "text",
                    "contentArea": {"identifier": "main", "colPos": 0},
                    "fields": ["header", "bodytext"],
                    "children": []
                }
            ]
        }
    ]
}
```

### Page

The URL of the HTML page, its language, and its title. The title is the one given by the page title providers of TYPO3, without the website name.

The HTML page links to the JSON with `<link rel="alternate" type="application/json">`. URLs never repeat tracking parameters, or parameters without a valid `cHash`.

### Records

Records are grouped by table, with the UID as key. They only contain fields that are rendered on the page.

- `_type` is the record type, such as the `CType` of a content element, for tables that have types. It is also available as `type` in the structure.
- Values are raw database values, not the rendered HTML.
- The UID is the row that holds the values. On a translated page, this is the UID of the translation.
- Rendered fields with an empty value are included.

### Layout

The backend layout of the page: Its content areas, their position in the grid, and the records in each of them, in rendering order.

- Rows and columns are counted from 1. Placeholder cells are left out, but keep their space in the grid.
- Content areas without rendered records have an empty `records` list.
- `layout` is missing if the page has no backend layout. Pages that have not selected one use the default layout of TYPO3.
- The grid is the arrangement in the backend. The website can look different.

### Structure

A tree of the records in rendering order. A record that is rendered in several places is listed at each of them, but only once in `records`.

- `fields` are the fields of the record rendered at this position.
- `children` are records rendered inside the record, such as the content of a container or an "Insert records" element.
- `contentArea` is the content area that holds the record. It is known if the template uses `f:render.contentArea`. Otherwise, it is inferred by comparing the `colPos` of the record with the backend layout. That is only done for content elements that are rendered directly on the page and stored on the same page. A footer from another page, for example, can have the same `colPos` without belonging to the content area.
- A record that has no rendered fields, but contains records that do, is part of the structure, but not of `records`.

### Schema

The schema describes the tables and fields on the requested page, using labels in the language of the page. Rich text fields have `contentMediaType: text/html`. It does not describe tables and fields that the page does not render.

### Nicer URLs

Map the page types in the site configuration to use URLs such as `/my-page/fields.json`. The link to the schema is adapted automatically.

```yaml
routeEnhancers:
  PageTypeSuffix:
    type: PageType
    default: '/'
    index: ''
    map:
      fields.json: 1766580
      fields.schema.json: 1766581
```

## Settings

| Setting | Default | Description |
| --- | --- | --- |
| `jsonPage.typeNum` | `1766580` | Page type number of the data |
| `jsonPage.schemaTypeNum` | `1766581` | Page type number of the schema |
| `jsonPage.alternateLink` | `true` | Link to the JSON in the HTML head |
| `jsonPage.cache` | `true` | Store the JSON in the page cache |

Flush all caches after changing a setting in a file.

## Caching

Data and schema are ordinary entries in the TYPO3 page cache, with the same cache tags and lifetime as the page. They are flushed whenever the page is, also when only a single content element changes. Browsers and proxies are told not to store them.

They are not cached if:

- `jsonPage.cache` is disabled
- the page itself is not cacheable, for example because of `config.no_cache = 1`
- a field is rendered inside a `USER_INT` or `COA_INT` object, because its value can differ between visitors

## Limitations

- The JSON has the same access restrictions as the page. Anyone who can open the page can read the raw values of its rendered fields.
- Only `f:render.text` is covered. Output such as `{record.header}` or `f:format.html` is not collected.
- Fluid views that are created without a request are not collected.
- A listener that calls `setRenderedText()` stops the event. Register it with `after: 'json-page/collect-rendered-field'`.
- Nesting is known for records rendered by TYPO3: `f:render.record`, `f:render.contentArea`, `f:cObject`, `CONTENT`, and `RECORDS`. Records that a template loops over by itself, such as Extbase models in a plugin, are all listed directly inside the surrounding record.
- Fluid components are not part of the structure.
