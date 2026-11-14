// Import this FIRST in a test file (before the Vue screens).
// It swaps the Inertia library for the fake in helpers/inertia.js.
import { vi } from 'vitest'
import { reactive } from 'vue'

vi.mock('@inertiajs/vue3', async () => {
  const m = await import('./inertia.js')
  return {
    router: m.inertia.router,
    Head: m.Head,
    Link: m.Link,
    usePage: () => m.inertia.page,
    useForm: (data) => {
      // Enough of Inertia's form helper for screens that read/write fields and submit.
      // Fields are reactive (typing updates the screen) and every submit is a spy
      // so a test can see what was sent and where. The latest form is in inertia.forms.
      const form = reactive({
        ...data, errors: {}, processing: false, recentlySuccessful: false,
        post: vi.fn(), put: vi.fn(), patch: vi.fn(), delete: vi.fn(), get: vi.fn(),
        reset: vi.fn(), clearErrors: vi.fn(), setError: vi.fn(),
        transform(fn) { this._transform = fn; return this },
        data() { return Object.fromEntries(Object.keys(data).map((k) => [k, form[k]])) },
      })
      m.inertia.forms.push(form)
      return form
    },
  }
})
