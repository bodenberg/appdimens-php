# Security

Report a vulnerability in private, with
[GitHub security advisories](https://github.com/bodenberg/appdimens-php/security/advisories/new). Please do not open a
public issue.

What the library promises:

- Formulas and JSON documents are data. They are parsed, never run as PHP, and always finish.
- `Literals::style()` and `ClassCompiler` refuse text that could end a declaration, a rule or the `<style>` element.
- `Literals::value()` and `Literals::stylesheet()` replace names and keep the rest of the CSS as it was, so pass them only
  CSS that you trust.
- `ClientHints` treats every header as text from a stranger and answers null when one is odd.
