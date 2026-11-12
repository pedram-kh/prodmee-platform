/*
 * Tokens only (P1-03, D3; P4 = A). Outside src/shared/design-system/tokens.css, styles may not
 * contain raw colours (hex, rgb()/hsl()/…, named colours) or pixel values; unitless design values
 * (z-index, font-weight, font-family, line-height) must be var(--…). The phone breakpoint
 * `@media (max-width: 760px)` is the one allowed px (tokens.spec.ts pins its value).
 */
export default {
  extends: ['stylelint-config-recommended-vue'],
  plugins: ['stylelint-declaration-strict-value'],
  ignoreFiles: ['dist/**', 'coverage/**', 'node_modules/**', 'src/shared/design-system/tokens.css'],
  rules: {
    'color-no-hex': true,
    'color-named': 'never',
    'function-disallowed-list': [
      'rgb',
      'rgba',
      'hsl',
      'hsla',
      'hwb',
      'lab',
      'lch',
      'oklab',
      'oklch',
      'color',
    ],
    'unit-disallowed-list': [
      ['px', 'pt', 'em', 'cm', 'mm', 'in'],
      { ignoreMediaFeatureNames: { px: ['max-width'] } },
    ],
    'scale-unlimited/declaration-strict-value': [
      ['z-index', 'font-weight', 'font-family', 'line-height', 'letter-spacing'],
      { ignoreValues: ['inherit', 'normal', '0', '1'], disableFix: true },
    ],
  },
}
