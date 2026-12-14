import type { ReactNode } from 'react'
import { cn } from '@/shared/utils/cn'
import {
  parseBlocks,
  parseInline,
  type Block,
  type ListItem,
} from '@/shared/lib/markdownParse'

/**
 * Shared Markdown renderer (React nodes only — never injects raw HTML).
 * Supports: headings, paragraphs, bold/italic, inline code, fenced code,
 * ordered/unordered lists, task checklists (`- [ ]` / `- [x]`), tables,
 * blockquotes, links, and horizontal rules.
 */
export function Markdown({ content, className }: { content: string; className?: string }) {
  const blocks = parseBlocks(content)

  return (
    <div className={cn('space-y-3 text-sm leading-relaxed text-foreground', className)}>
      {blocks.map((block, index) => renderBlock(block, index))}
    </div>
  )
}

function renderInline(text: string): ReactNode[] {
  return parseInline(text).map((token, index) => {
    switch (token.type) {
      case 'strong':
        return (
          <strong key={index} className="font-semibold text-foreground">
            {token.content}
          </strong>
        )
      case 'em':
        return (
          <em key={index} className="italic">
            {token.content}
          </em>
        )
      case 'code':
        return (
          <code key={index} className="rounded bg-surface-2 px-1.5 py-0.5 font-mono text-[13px]">
            {token.content}
          </code>
        )
      case 'link':
        return (
          <a key={index} href={token.href} target="_blank" rel="noreferrer" className="text-primary underline">
            {token.content}
          </a>
        )
      default:
        return <span key={index}>{token.content}</span>
    }
  })
}

function renderListItem(item: ListItem, index: number): ReactNode {
  if (item.checked === null) {
    return <li key={index}>{renderInline(item.text)}</li>
  }

  return (
    <li key={index} className="list-none">
      <label className="flex items-start gap-2">
        <input
          type="checkbox"
          checked={item.checked}
          readOnly
          disabled
          className="mt-1 size-3.5 shrink-0 accent-[var(--color-primary,var(--ws-accent,#1a5f4a))]"
          aria-label={item.checked ? 'Concluído' : 'Pendente'}
        />
        <span className={item.checked ? 'text-muted line-through' : undefined}>{renderInline(item.text)}</span>
      </label>
    </li>
  )
}

function renderBlock(block: Block, key: number): ReactNode {
  const headingClasses: Record<number, string> = {
    1: 'text-lg font-semibold',
    2: 'text-base font-semibold',
    3: 'text-sm font-semibold',
    4: 'text-sm font-semibold',
    5: 'text-sm font-medium',
    6: 'text-sm font-medium',
  }

  switch (block.type) {
    case 'heading':
      return (
        <div key={key} className={`pt-1 text-foreground ${headingClasses[block.level] ?? 'text-sm'}`}>
          {renderInline(block.text)}
        </div>
      )
    case 'paragraph':
      return <p key={key}>{renderInline(block.text)}</p>
    case 'code':
      return (
        <pre key={key} className="overflow-x-auto rounded-lg border border-surface-3 bg-surface-2 p-3 font-mono text-[13px] text-foreground">
          <code>{block.code}</code>
        </pre>
      )
    case 'list': {
      const hasChecks = block.items.some((item) => item.checked !== null)
      if (block.ordered) {
        return (
          <ol key={key} className="list-decimal space-y-1 pl-6">
            {block.items.map((item, i) => renderListItem(item, i))}
          </ol>
        )
      }
      return (
        <ul key={key} className={cn('space-y-1', hasChecks ? 'pl-1' : 'list-disc pl-6')}>
          {block.items.map((item, i) => renderListItem(item, i))}
        </ul>
      )
    }
    case 'table':
      return (
        <div key={key} className="overflow-x-auto rounded-lg border border-surface-3">
          <table className="w-full text-sm">
            <thead>
              <tr className="bg-surface-2">
                {block.header.map((cell, i) => (
                  <th key={i} className="px-3 py-2 text-left font-semibold text-foreground">
                    {renderInline(cell)}
                  </th>
                ))}
              </tr>
            </thead>
            <tbody>
              {block.rows.map((row, r) => (
                <tr key={r} className="border-t border-surface-3">
                  {row.map((cell, c) => (
                    <td key={c} className="px-3 py-2 align-top text-muted">
                      {renderInline(cell)}
                    </td>
                  ))}
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )
    case 'quote':
      return (
        <blockquote key={key} className="border-l-2 border-primary/40 pl-3 text-muted">
          {renderInline(block.text)}
        </blockquote>
      )
    case 'rule':
      return <hr key={key} className="border-surface-3" />
  }
}
