# Design rules of the app

One look and one set of words for every screen. New screens use the pieces below instead of styling their own; a
screen that needs something else adds it here first. Ahmed approved the look on 2026-12-26.

## Tokens (`frontend/src/styles.css`)

| Token | Use |
| --- | --- |
| `brand-50` … `brand-950` | Petrol green: main buttons, links, the open page in the menu. `brand-700` is the main one. |
| `canvas` | The page background; cards are white on top of it. |
| `slate-*` | Text (`900` titles, `700` body, `600` secondary) and lines (`200`). Nothing lighter than `500` for text. |
| `red`, `amber`, `emerald`, `sky` | States only, through `Badge` and `Problem`, never as decoration. |

- Text sizes are a little larger than Tailwind's defaults because Arabic letters are smaller at the same size.
- IBM Plex Sans Arabic ships Regular and Bold only, so `font-medium` and `font-semibold` are Bold.
- Anything pressed is at least 44px high. Fields are 16px on phones, or iOS zooms the page.

## Pieces

| Piece | Where |
| --- | --- |
| `PageHeader`, `BackLink` | Top of every page: the way back, the title with its badge, then the actions. |
| `Badge` | A state in one or two words. `good` done or running, `info` in progress, `warn` needs someone, `bad` late or stopped, `neutral` the rest. |
| `ListBody`, `ListRow` | Every list: loading, nothing yet (with what to do), nothing matching (with Clear filters), rows, paging. |
| `Filters` | Search always visible; on a phone the other filters open in a panel with their count on the button. |
| `rm-table` | Tables. On a phone each row becomes a two-sided entry: give cells `data-slot="title"`, `"value"`, `"sub"`, `"wide"` or `"skip"`, and `data-label` where the figure needs its name. |
| `Disclosure` | Fields most people skip, folded under a line that says what is inside. It opens itself when one of them has an error. |
| `Label` | `optional` marks what may stay empty. A money field names the currency with `currencyName` (ج.م.), as the amounts do. |
| `EmptyState`, `Problem`, `Sheet`, `Menu`, `PasswordInput` | As named, in `components/ui`. |

## Layout

- Staff: a sidebar in the order the work happens (property, money, settings). On a phone, a bottom bar with Home,
  Units, plus, Renters and More; More lists every page.
- Renters: a bottom bar of five at most; the rest is under More.
- No page scrolls sideways at 360px. `tests/phone.spec.ts` checks the pages with the longest rows.
- In a form the main button comes first and Cancel after it, both at the start side. In a form of several steps Back comes
  first, on the side it leads to.

## Email

Every email goes out through `Kernel\Mail\MailPage`: who it is from (the account's name for renters, the app's name
otherwise), what happened, one button with its link written out, and why it came. It loads no images. Emails still
carry no amounts or notes.

## Words and figures

- Arabic is simple Modern Standard Arabic, not slang and not legal wording: «دفعات للمراجعة», «ينتهي قريبًا».
- One name per thing everywhere: الوحدة، المستأجر، العقد، المستحق، الدفعة، الإيصال، التأمين.
- Digits are Latin (7,000) in both languages, like the receipts and the fields. Use `lib/format.ts` and
  `formatMoney`, never `Intl` directly.
- Dates carry the month in words (1 ديسمبر 2026). A late amount says by how many days, counted after the grace days.
- A name typed by someone (`unit.name`, a title, a file name) that shares a line with other text goes in `<bdi>`;
  numbers and codes use `<bdi dir="ltr">`.

## Paper

Receipts, statements and reports are one family: `Kernel\Paper\PaperPage` gives the band with the issuer's name and
what the document is, the figure to look for first, the facts, the table and the page number. A new document passes
its body to it and adds no style of its own.

- Amounts go through `MoneyText` and dates through `DateText`, so paper and screen read the same: 7,000 ج.م.,
  1 ديسمبر 2026, and a whole month by its name instead of two dates.
- CSV files keep stored dates and plain numbers, because a spreadsheet sorts and adds them.
- Statement columns are «المستحق» and «المدفوع», as on the screen, not the accounting words.
- The account's logo, when there is one, stands on white at the start of the band and fits 32 by 14 mm.
- A receipt also gives the amount in words (`AmountInWords`) under the figure, and an empty line to sign on beside the
  approver's name.
