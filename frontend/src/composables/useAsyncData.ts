import { onMounted, ref, watch, type WatchSource } from 'vue'

export function useAsyncData<T>(loader: () => Promise<T>, source?: WatchSource) {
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

  if (source) {
    watch(source, () => {
      void load()
    }, { immediate: true })
  } else {
    onMounted(() => {
      void load()
    })
  }

  return { data, loading, error, load }
}
