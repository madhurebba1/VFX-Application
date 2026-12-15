import { onMounted, ref } from 'vue'

export function useAsyncData<T>(loader: () => Promise<T>) {
  const data = ref<T | null>(null)
  const loading = ref(true)
  const error = ref('')

  async function load() {
    loading.value = true
    error.value = ''
    try {
      data.value = await loader()
    } catch (cause) {
      data.value = null
      error.value = cause instanceof Error ? cause.message : 'Something went wrong.'
    } finally {
      loading.value = false
    }
  }

  onMounted(() => {
    void load()
  })

  return { data, loading, error, load }
}
