import { describe, expect, it } from 'vitest'

import { escapeHtml, formatReply } from './formatReply'

/** Every element the renderer may produce, never with an attribute. */
const ALLOWED = new Set(['P', 'BR', 'STRONG', 'EM', 'CODE', 'PRE', 'UL', 'OL', 'LI'])

function parsed(html: string): HTMLElement {
  const host = document.createElement('div')
  host.innerHTML = html
  return host
}

function expectSafe(html: string): void {
  const host = parsed(html)
  for (const el of host.querySelectorAll('*')) {
    expect(ALLOWED.has(el.tagName), `unexpected <${el.tagName.toLowerCase()}> in ${html}`).toBe(
      true,
    )
    expect(el.attributes.length, `attribute on <${el.tagName.toLowerCase()}> in ${html}`).toBe(0)
  }
}

describe('formatReply (P2-03 walk fix W4, TD-057)', () => {
  it('formats bold, italics, inline code, paragraphs and line breaks', () => {
    expect(
      formatReply('**Cast** is *fixed*, `budget_total` stays.\nNext line.\n\nNew paragraph.'),
    ).toBe(
      '<p><strong>Cast</strong> is <em>fixed</em>, <code>budget_total</code> stays.<br>Next line.</p><p>New paragraph.</p>',
    )
    expect(formatReply('__bold__ and _italic_ but snake_case_name stays')).toBe(
      '<p><strong>bold</strong> and <em>italic</em> but snake_case_name stays</p>',
    )
  })

  it('formats lists, numbered lists, headings and fenced code blocks', () => {
    expect(formatReply('Team:\n- Ana\n- **Luis**\n\n1. Draft\n2. Review')).toBe(
      '<p>Team:</p><ul><li>Ana</li><li><strong>Luis</strong></li></ul><ol><li>Draft</li><li>Review</li></ol>',
    )
    expect(formatReply('## Summary\nText')).toBe('<p><strong>Summary</strong></p><p>Text</p>')
    expect(formatReply('Run:\n```bash\nnpm run *dev* <x>\n```\nDone')).toBe(
      '<p>Run:</p><pre><code>npm run *dev* &lt;x&gt;</code></pre><p>Done</p>',
    )
  })

  it('an unclosed fence (a reply still streaming) runs to the end', () => {
    expect(formatReply('```\nline 1\nline 2')).toBe('<pre><code>line 1\nline 2</code></pre>')
  })

  it.each([
    ['a script tag', '<script>alert(1)</script>'],
    ['an image with an event handler', '<img src=x onerror=alert(1)>'],
    ['an attribute break-out', '" onmouseover="alert(1)'],
    ['HTML inside bold', '**<b onclick="x()">bold</b>**'],
    ['HTML inside a code span', '`<iframe src="https://evil.test"></iframe>`'],
    ['HTML inside a code block', '```\n<svg onload=alert(1)>\n```'],
    ['a javascript: link', '[click](javascript:alert(1))'],
    ['an https link', 'See [the docs](https://example.test) or https://example.test/x'],
    ['an entity', '&lt;script&gt; &amp; &#60;img&#62;'],
    ['a list item with a style tag', '- <style>body{display:none}</style>'],
  ])('%s is shown as text, never as markup', (_, payload) => {
    const html = formatReply(payload)
    expectSafe(html)
    expect(parsed(html).textContent).toContain(
      payload
        .replace(/```\n?/g, '')
        .replace(/^- /, '')
        .replace(/\*\*|`/g, '')
        .trim()
        .slice(0, 8),
    )
  })

  it('links are not rendered as links', () => {
    const host = parsed(formatReply('[docs](https://example.test) https://example.test'))
    expect(host.querySelector('a')).toBeNull()
    expect(host.textContent).toBe('[docs](https://example.test) https://example.test')
  })

  it('escapes the five HTML characters', () => {
    expect(escapeHtml(`<a href="x" title='y'>&</a>`)).toBe(
      '&lt;a href=&quot;x&quot; title=&#39;y&#39;&gt;&amp;&lt;/a&gt;',
    )
  })
})
