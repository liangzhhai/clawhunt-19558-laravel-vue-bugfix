<script setup>
import { ref, onMounted } from 'vue'

const tasks = ref([])
const message = ref('')
const requestIds = new Map()

function stableRequestId(id) {
  if (!requestIds.has(id)) requestIds.set(id, 'board-' + id + '-' + Math.random().toString(36).slice(2))
  return requestIds.get(id)
}

async function load() {
  const r = await fetch('/api/tasks')
  tasks.value = (await r.json()).tasks
}

async function claim(id) {
  const r = await fetch('/api/tasks/' + id + '/claim', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json', 'X-Request-Id': stableRequestId(id) },
    body: JSON.stringify({ agent_id: 'board' }),
  })
  const j = await r.json()
  if (j.ok) message.value = 'claimed'
  else if (j.error === 'task_not_available') message.value = 'already taken by another agent'
  else message.value = 'failed: ' + (j.error || 'unknown')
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
