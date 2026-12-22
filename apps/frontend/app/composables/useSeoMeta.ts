import { watchEffect } from 'vue'

export function useSeoMeta(fields: {
  title: () => string
  ogTitle: () => string
  description?: () => string
  ogDescription?: () => string
}) {
  watchEffect(() => {
    document.title = fields.title()
    const tags = []
    for (const [name, value] of Object.entries({
      'og:title': fields.ogTitle, description: fields.description, 'og:description': fields.ogDescription,
    })) {
      if (!value) continue
      const tag = document.createElement('meta')
      tag.dataset.page = ''
      tag.setAttribute(name.startsWith('og:') ? 'property' : 'name', name)
      tag.content = value()
      tags.push(tag)
    }
    document.head.querySelectorAll('[data-page]').forEach(tag => tag.remove())
    document.head.append(...tags)
  })
}
