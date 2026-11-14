// Shared fake of '@inertiajs/vue3' used by every page test.
// `inertia.router.post/get/visit` are spies so a test can see where a click goes.
import { vi } from 'vitest'
import { defineComponent, h } from 'vue'

export const inertia = {
  router: {
    post: vi.fn(),
    get: vi.fn(),
    visit: vi.fn(),
    put: vi.fn(),
    patch: vi.fn(),
    delete: vi.fn(),
    reload: vi.fn(),
  },
  forms: [],   // every useForm() made by the screen under test, newest last
  page: { props: { auth: { user: { id: 1, name: 'Test User', email: 't@t.test', is_super_admin: true, role: 'company_admin', company_id: 1 } }, enabledFeatures: null } },
}

export const Head = defineComponent({ name: 'Head', render: () => null })
export const Link = defineComponent({
  name: 'Link',
  props: { href: { type: String, default: '' } },
  render() { return h('a', { href: this.href }, this.$slots.default?.()) },
})

export function resetInertia() {
  Object.values(inertia.router).forEach((f) => f.mockReset())
  inertia.forms.length = 0
}
