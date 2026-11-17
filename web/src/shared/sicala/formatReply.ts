/*
 * Sícala's replies, formatted (P2-03 walk fix W4, TD-057). Our own small renderer, no library.
 *
 * Safety: the model's text is untrusted. Every character that means something in HTML is escaped
 * FIRST (`escapeHtml`); only then are Markdown markers turned into a fixed set of tags, none with
 * an attribute: p, br, strong, em, code, pre, ul, ol, li. Raw HTML in a reply shows as text. Links
 * are not rendered as links: a URL stays plain text. The result is the only string the panel
 * passes to `v-html`.
 *
 * Supported: paragraphs (blank lines), line breaks, **bold** and __bold__, *italics* and _italics_
 * (underscores only at word edges, so snake_case stays), `inline code`, ``` fenced code blocks ```,
 * "- ", "* " and "+ " lists, "1. " numbered lists, and "#" headings shown as a bold line.
 */

const ESCAPES: Record<string, string> = {
  '&': '&amp;',
  '<': '&lt;',
  '>': '&gt;',
  '"': '&quot;',
  "'": '&#39;',
}

export function escapeHtml(text: string): string {
  return text.replace(/[&<>"']/g, (c) => ESCAPES[c] ?? c)
}

/** Placeholders for code spans while the other markers are applied (private-use characters). */
const CODE_OPEN = ''
const CODE_CLOSE = ''

function inline(escaped: string): string {
  const spans: string[] = []
  let text = escaped.replace(/`([^`\n]+)`/g, (_, code: string) => {
    spans.push(code)
    return `${CODE_OPEN}${spans.length - 1}${CODE_CLOSE}`
  })
  text = text
    .replace(/\*\*(?=\S)([^*\n]*?\S)\*\*/g, '<strong>$1</strong>')
    .replace(/(^|[^\w])__(?=\S)([^_\n]*?\S)__(?![\w])/g, '$1<strong>$2</strong>')
    .replace(/(^|[^*\w])\*(?=\S)([^*\n]*?\S)\*(?![*\w])/g, '$1<em>$2</em>')
    .replace(/(^|[^\w])_(?=\S)([^_\n]*?\S)_(?![\w])/g, '$1<em>$2</em>')
  return text.replace(
    new RegExp(`${CODE_OPEN}(\\d+)${CODE_CLOSE}`, 'g'),
    (_, i: string) => `<code>${spans[Number(i)] ?? ''}</code>`,
  )
}

const BULLET = /^\s{0,3}[-*+]\s+(.*)$/
const NUMBERED = /^\s{0,3}\d{1,3}[.)]\s+(.*)$/
const HEADING = /^\s{0,3}#{1,6}\s+(.*?)\s*#*\s*$/

function block(lines: string[]): string {
  const out: string[] = []
  let paragraph: string[] = []
  let list: { tag: 'ul' | 'ol'; items: string[] } | null = null

  const flushParagraph = () => {
    if (paragraph.length) out.push(`<p>${paragraph.map(inline).join('<br>')}</p>`)
    paragraph = []
  }
  const flushList = () => {
    if (list)
      out.push(
        `<${list.tag}>${list.items.map((i) => `<li>${inline(i)}</li>`).join('')}</${list.tag}>`,
      )
    list = null
  }

  for (const line of lines) {
    const bullet = BULLET.exec(line)
    const numbered = bullet ? null : NUMBERED.exec(line)
    const heading = HEADING.exec(line)
    if (bullet || numbered) {
      flushParagraph()
      const tag = bullet ? 'ul' : 'ol'
      if (list && list.tag !== tag) flushList()
      list ??= { tag, items: [] }
      list.items.push((bullet ?? numbered)?.[1] ?? '')
    } else if (heading) {
      flushParagraph()
      flushList()
      out.push(`<p><strong>${inline(heading[1] ?? '')}</strong></p>`)
    } else {
      flushList()
      paragraph.push(line)
    }
  }
  flushParagraph()
  flushList()
  return out.join('')
}

export function formatReply(text: string): string {
  const escaped = escapeHtml(text.replace(/\r\n?/g, '\n'))
  const parts = escaped.split(/^```[^\n]*\n?/m)
  const out: string[] = []
  parts.forEach((part, i) => {
    if (i % 2 === 1) {
      // Inside a fence (an unclosed fence runs to the end, as while a reply streams).
      out.push(`<pre><code>${part.replace(/\n$/, '')}</code></pre>`)
      return
    }
    for (const chunk of part.split(/\n[ \t]*\n+/)) {
      const lines = chunk.split('\n').filter((l) => l.trim() !== '')
      if (lines.length) out.push(block(lines))
    }
  })
  return out.join('')
}
