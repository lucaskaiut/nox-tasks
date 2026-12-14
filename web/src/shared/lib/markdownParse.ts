/**
 * Pure Markdown block/inline parser for the shared renderer.
 * No HTML — tokens only (safe for React node rendering).
 */

export type InlineToken =
  | { type: 'text'; content: string }
  | { type: 'strong'; content: string }
  | { type: 'em'; content: string }
  | { type: 'code'; content: string }
  | { type: 'link'; content: string; href: string }

export type ListItem = { text: string; checked: boolean | null }

export type Block =
  | { type: 'heading'; level: number; text: string }
  | { type: 'paragraph'; text: string }
  | { type: 'code'; code: string }
  | { type: 'list'; ordered: boolean; items: ListItem[] }
  | { type: 'table'; header: string[]; rows: string[][] }
  | { type: 'quote'; text: string }
  | { type: 'rule' }

/** Allow http(s), mailto, hash, and relative paths; reject javascript: and similar. */
export function sanitizeHref(href: string): string | null {
  const trimmed = href.trim()
  if (!trimmed) return null
  if (/^(https?:|mailto:|#|\/|\.\/|\.\.\/)/i.test(trimmed)) return trimmed
  if (/^[a-z0-9][-a-z0-9+.]*:/i.test(trimmed)) return null
  return trimmed
}

export function parseInline(text: string): InlineToken[] {
  const regex = /(\*\*[^*]+\*\*|\*[^*]+\*|`[^`]+`|\[[^\]]*\]\([^)]*\))/g
  const tokens: InlineToken[] = []
  let lastIndex = 0
  let match: RegExpExecArray | null

  const pushText = (value: string) => {
    if (value !== '') tokens.push({ type: 'text', content: value })
  }

  while ((match = regex.exec(text)) !== null) {
    pushText(text.slice(lastIndex, match.index))

    const raw = match[0]

    if (raw.startsWith('**')) {
      tokens.push({ type: 'strong', content: raw.slice(2, -2) })
    } else if (raw.startsWith('*')) {
      tokens.push({ type: 'em', content: raw.slice(1, -1) })
    } else if (raw.startsWith('`')) {
      tokens.push({ type: 'code', content: raw.slice(1, -1) })
    } else {
      const linkMatch = raw.match(/^\[([^\]]*)\]\(([^)]*)\)$/)
      if (linkMatch) {
        const href = sanitizeHref(linkMatch[2])
        if (href) {
          tokens.push({ type: 'link', content: linkMatch[1], href })
        } else {
          pushText(linkMatch[1])
        }
      } else {
        pushText(raw)
      }
    }

    lastIndex = regex.lastIndex
  }

  pushText(text.slice(lastIndex))

  return tokens
}

function parseListItem(raw: string): ListItem {
  const checkbox = raw.match(/^\[([ xX])\]\s+(.*)$/)
  if (checkbox) {
    return { text: checkbox[2], checked: checkbox[1].toLowerCase() === 'x' }
  }
  return { text: raw, checked: null }
}

export function parseBlocks(content: string): Block[] {
  const lines = content.split('\n')
  const blocks: Block[] = []
  let index = 0

  const collectParagraph = (start: string): string => {
    const buffer = [start]
    while (
      index + 1 < lines.length &&
      lines[index + 1].trim() !== '' &&
      !isBlockStart(lines[index + 1])
    ) {
      index += 1
      buffer.push(lines[index].trim())
    }
    return buffer.join(' ')
  }

  while (index < lines.length) {
    const line = lines[index]

    if (line.trim() === '') {
      index += 1
      continue
    }

    if (line.startsWith('```')) {
      const codeLines: string[] = []
      index += 1
      while (index < lines.length && !lines[index].startsWith('```')) {
        codeLines.push(lines[index])
        index += 1
      }
      index += 1
      blocks.push({ type: 'code', code: codeLines.join('\n') })
      continue
    }

    const heading = line.match(/^(#{1,6})\s+(.*)$/)
    if (heading) {
      blocks.push({ type: 'heading', level: heading[1].length, text: heading[2] })
      index += 1
      continue
    }

    if (/^(\s*[-*_])(\s*)$/.test(line.trim()) || /^(-{3,}|\*{3,}|_{3,})\s*$/.test(line.trim())) {
      blocks.push({ type: 'rule' })
      index += 1
      continue
    }

    if (/^\s*[-*+]\s+/.test(line)) {
      const items: ListItem[] = []
      while (index < lines.length && /^\s*[-*+]\s+/.test(lines[index])) {
        items.push(parseListItem(lines[index].replace(/^\s*[-*+]\s+/, '')))
        index += 1
      }
      blocks.push({ type: 'list', ordered: false, items })
      continue
    }

    if (/^\s*\d+[.)]\s+/.test(line)) {
      const items: ListItem[] = []
      while (index < lines.length && /^\s*\d+[.)]\s+/.test(lines[index])) {
        items.push(parseListItem(lines[index].replace(/^\s*\d+[.)]\s+/, '')))
        index += 1
      }
      blocks.push({ type: 'list', ordered: true, items })
      continue
    }

    if (line.startsWith('>')) {
      const quoteLines = [line.replace(/^>\s?/, '')]
      while (index + 1 < lines.length && lines[index + 1].startsWith('>')) {
        index += 1
        quoteLines.push(lines[index].replace(/^>\s?/, ''))
      }
      blocks.push({ type: 'quote', text: quoteLines.join(' ') })
      index += 1
      continue
    }

    if (line.includes('|') && index + 1 < lines.length && /^\s*\|?[\s:-]+\|[\s:|-]*$/.test(lines[index + 1])) {
      const header = splitTableRow(line)
      index += 2
      const rows: string[][] = []
      while (index < lines.length && lines[index].includes('|')) {
        rows.push(splitTableRow(lines[index]))
        index += 1
      }
      blocks.push({ type: 'table', header, rows })
      continue
    }

    blocks.push({ type: 'paragraph', text: collectParagraph(line.trim()) })
    index += 1
  }

  return blocks
}

function isBlockStart(line: string): boolean {
  const trimmed = line.trim()
  return (
    trimmed.startsWith('#') ||
    trimmed.startsWith('```') ||
    trimmed.startsWith('>') ||
    trimmed.startsWith('- ') ||
    trimmed.startsWith('* ') ||
    trimmed.startsWith('+ ') ||
    /^\d+[.)]\s+/.test(trimmed) ||
    trimmed.includes('|')
  )
}

function splitTableRow(line: string): string[] {
  return line
    .trim()
    .replace(/^\|/, '')
    .replace(/\|$/, '')
    .split('|')
    .map((cell) => cell.trim())
}
