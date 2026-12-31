<script setup>
import { ref, onMounted } from 'vue'

const tasks = ref([])
const message = ref('')

async function load() {
  const r = await fetch('/api/tasks')
  tasks.value = (await r.json()).tasks
}

async function claim(id) {
  const r = await fetch('/api/tasks/' + id + '/claim', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ agent_id: 'board', request_id: String(Date.now()) }),
  })
  const j = await r.json()
  message.value = j.ok ? 'claimed' : 'failed'
  await load()
}

onMounted(load)
</script>

<template>
  <section>
    <h1>Shared Task Board</h1>
    <p>{{ message }}</p>
    <ul>
      <li v-for="t in tasks" :key="t.id">
        {{ t.title }} — {{ t.status }}
        <button @click="claim(t.id)">Claim</button>
      </li>
    </ul>
  </section>
</template>
