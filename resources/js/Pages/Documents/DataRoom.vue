<template>
  <Head :title="`Data Room — ${company.name}`" />
  <ZaveroLayout accent="blue">
    <div class="pagehead">
      <div>
        <Link :href="`/companies/${company.id}`" class="small dr-back">← {{ company.name }}</Link>
        <h2><span aria-hidden="true">📁</span> Data Room</h2>
      </div>
      <div class="actions">
        <dl class="dr-stats">
          <div><dt>Total Files</dt><dd class="num">{{ documents.length }}</dd></div>
          <div><dt>Sections Used</dt><dd class="num">{{ sectionsWithFiles }}</dd></div>
          <div><dt>Last Upload</dt><dd>{{ lastUpload ? formatDate(lastUpload) : '—' }}</dd></div>
        </dl>
        <button type="button" class="btn" @click="openUploadModal()">Upload Document</button>
      </div>
    </div>

    <p v-if="$page.props.flash?.success" class="note ok">{{ $page.props.flash.success }}</p>
    <p v-if="$page.props.flash?.error" class="note bad">{{ $page.props.flash.error }}</p>

    <div class="dr-layout">
      <!-- the sections -->
      <aside class="card dr-side">
        <p class="eyebrow">Sections</p>
        <nav class="dr-sections" aria-label="Sections">
          <button type="button" class="dr-sec" :class="{ on: activeSection === 'all' }" :aria-pressed="String(activeSection === 'all')" @click="activeSection = 'all'">
            <span class="dr-ic tone-blue" aria-hidden="true">📂</span>
            <span class="dr-sec-name">All Documents</span>
            <span class="dr-count">{{ documents.length }}</span>
          </button>
          <button v-for="(label, key) in sections" :key="key" type="button" class="dr-sec" :class="{ on: activeSection === key }" :aria-pressed="String(activeSection === key)" @click="activeSection = key">
            <span class="dr-ic" :class="sectionTone(key)" aria-hidden="true">{{ sectionIcon(key) }}</span>
            <span class="dr-sec-name">{{ label }}</span>
            <span class="dr-count">{{ sectionCounts[key] ?? 0 }}</span>
          </button>
        </nav>
        <button type="button" class="btn btn-line sm dr-add" @click="openUploadModal(activeSection !== 'all' ? activeSection : '')">+ Add to {{ activeSection === 'all' ? 'Data Room' : sections[activeSection] }}</button>
      </aside>

      <!-- the documents -->
      <div class="dr-main">
        <div class="row dr-main-head">
          <div class="row gap2">
            <span class="dr-head-ic" aria-hidden="true">{{ activeSection === 'all' ? '📂' : sectionIcon(activeSection) }}</span>
            <div>
              <h3 class="mb0">{{ activeSection === 'all' ? 'All Documents' : sections[activeSection] }}</h3>
              <p class="mute small mb0">{{ filteredDocs.length }} document{{ filteredDocs.length !== 1 ? 's' : '' }}</p>
            </div>
          </div>
          <div class="dr-search">
            <label for="dr-search" class="vh">Search documents</label>
            <input id="dr-search" v-model="searchQuery" type="search" placeholder="Search documents…" class="inp" />
          </div>
        </div>

        <div v-if="filteredDocs.length === 0" class="empty dr-empty">
          <span class="dr-head-ic" aria-hidden="true">{{ activeSection === 'all' ? '📂' : sectionIcon(activeSection) }}</span>
          <strong>{{ searchQuery ? 'No documents match your search' : 'No documents here yet' }}</strong>
          <p class="mute small mb0">{{ searchQuery ? 'Try a different keyword' : `Upload your first document to ${activeSection === 'all' ? 'the data room' : sections[activeSection]}` }}</p>
          <button v-if="!searchQuery" type="button" class="btn" @click="openUploadModal(activeSection !== 'all' ? activeSection : '')">Upload Document</button>
        </div>

        <div v-else class="dr-grid">
          <article v-for="doc in filteredDocs" :key="doc.id" class="card dr-doc" :class="fileTone(doc.mime_type)">
            <div class="dr-doc-head">
              <span class="dr-file-ic" aria-hidden="true">{{ fileIconEmoji(doc.mime_type) }}</span>
              <div class="dr-doc-title">
                <p class="mb0 dr-doc-name" :title="doc.name"><strong>{{ doc.name }}</strong></p>
                <p class="small mute mb0">{{ fileTypeLabel(doc.mime_type) }}</p>
              </div>
            </div>
            <span v-if="activeSection === 'all'" class="badge dr-tag" :class="sectionTone(doc.category)">{{ sectionIcon(doc.category) }} {{ sections[doc.category] ?? doc.category }}</span>
            <dl class="dr-meta">
              <div><dt class="vh">Uploaded by</dt><dd>{{ doc.uploader }}</dd></div>
              <div><dt class="vh">Uploaded on</dt><dd>{{ formatDate(doc.created_at) }}</dd></div>
            </dl>
            <div class="dr-actions">
              <a :href="`/companies/${company.id}/data-room/${doc.id}/download`" class="btn btn-line sm dr-download">Download</a>
              <button type="button" class="dr-ic-btn" :aria-label="'Rename ' + doc.name" title="Rename" @click="openRenameModal(doc)">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" /></svg>
              </button>
              <button type="button" class="dr-ic-btn dng" :aria-label="'Delete ' + doc.name" title="Delete" @click="confirmDelete(doc)">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" /></svg>
              </button>
            </div>
          </article>
        </div>
      </div>
    </div>

    <!-- upload a document -->
    <ZvModal :open="uploadModal.show" title="Upload Document" dismiss="none" @close="closeUploadModal">
      <div class="dr-form">
        <div class="drop dr-drop" :class="{ over: uploadModal.dragging, 'is-set': uploadModal.file }" role="button" tabindex="0" aria-label="Choose a file to upload" @dragover.prevent="uploadModal.dragging = true" @dragleave.prevent="uploadModal.dragging = false" @drop.prevent="handleDrop" @click="$refs.fileInput.click()" @keydown.enter.self.prevent="$refs.fileInput.click()" @keydown.space.self.prevent="$refs.fileInput.click()">
          <input ref="fileInput" type="file" class="inp vh" aria-label="File" tabindex="-1" accept=".xlsx,.xls,.csv,.pdf,.doc,.docx,.ppt,.pptx,.jpg,.jpeg,.png,.gif,.webp" @change="handleFileSelect" />
          <template v-if="!uploadModal.file">
            <strong>Drop file here or <span class="dr-link">click to browse</span></strong>
            <span class="small mute">Excel · CSV · PDF · Word · PowerPoint · Images · Max 50 MB</span>
          </template>
          <div v-else class="row gap3 dr-picked">
            <span class="dr-picked-ic" aria-hidden="true">{{ fileIconEmoji(uploadModal.fileMime) }}</span>
            <div>
              <p class="mb0"><strong>{{ uploadModal.file.name }}</strong></p>
              <p class="small mute mb0">{{ formatFileSize(uploadModal.file.size) }} · {{ fileTypeLabel(uploadModal.fileMime) }}</p>
            </div>
            <button type="button" class="dr-ic-btn dng" aria-label="Remove the file" @click.stop="clearFile">
              <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 18L18 6M6 6l12 12" /></svg>
            </button>
          </div>
        </div>

        <div class="fld">
          <span id="dr-section-label" class="fld-label">Section <span class="neg">*</span></span>
          <div class="dr-pick-sections" role="group" aria-labelledby="dr-section-label">
            <button v-for="(label, key) in sections" :key="key" type="button" class="btn sm" :class="{ 'btn-line': uploadModal.category !== key }" :aria-pressed="String(uploadModal.category === key)" @click="uploadModal.category = key"><span aria-hidden="true">{{ sectionIcon(key) }}</span> {{ label }}</button>
          </div>
        </div>

        <div class="fld">
          <label class="fld-label" for="dr-name">Document Name <span class="mute">(optional)</span></label>
          <input id="dr-name" v-model="uploadModal.name" type="text" class="inp" placeholder="Leave blank to use original filename" />
        </div>
      </div>
      <template #footer>
        <button type="button" class="btn btn-line" @click="closeUploadModal">Cancel</button>
        <button type="button" class="btn" :disabled="!uploadModal.file || !uploadModal.category || uploadModal.loading" @click="submitUpload">{{ uploadModal.loading ? 'Uploading…' : 'Upload Document' }}</button>
      </template>
    </ZvModal>

    <!-- rename a document -->
    <ZvModal :open="renameModal.show" title="Rename Document" dismiss="none" @close="renameModal.show = false">
      <div class="fld">
        <label class="fld-label" for="dr-rename">New Name</label>
        <input id="dr-rename" v-model="renameModal.name" type="text" class="inp" placeholder="Enter document name" @keyup.enter="submitRename" />
      </div>
      <template #footer>
        <button type="button" class="btn btn-line" @click="renameModal.show = false">Cancel</button>
        <button type="button" class="btn btn-amber" :disabled="!renameModal.name.trim() || renameModal.loading" @click="submitRename">{{ renameModal.loading ? 'Saving…' : 'Save Name' }}</button>
      </template>
    </ZvModal>

    <!-- delete a document -->
    <ZvModal :open="deleteModal.show" title="Delete Document?" @close="deleteModal.show = false">
      <p class="mb0">You are about to permanently delete:</p>
      <p class="dr-name-box mb0"><strong>{{ deleteModal.doc?.name }}</strong></p>
      <p class="small neg mb0">This action cannot be undone. The file will be removed from storage.</p>
      <template #footer>
        <button type="button" class="btn btn-line" @click="deleteModal.show = false">Cancel</button>
        <button type="button" class="btn btn-red" :disabled="deleteModal.loading" @click="executeDelete">{{ deleteModal.loading ? 'Deleting…' : 'Yes, Delete' }}</button>
      </template>
    </ZvModal>
  </ZaveroLayout>
</template>

<script setup>
import { ref, reactive, computed } from 'vue'
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3'
import ZaveroLayout from '@/Layouts/ZaveroLayout.vue'
import ZvModal from '@/Components/Zavero/ZvModal.vue'

const props = defineProps({
  company:       Object,
  documents:     Array,
  sections:      Object,
  sectionCounts: Object,
  lastUpload:    String,
})

// ── State ──────────────────────────────────────────────────────────────────────
const activeSection = ref('all')
const searchQuery   = ref('')
const fileInput     = ref(null)

// ── Computed ───────────────────────────────────────────────────────────────────
const filteredDocs = computed(() => {
  let docs = props.documents ?? []
  if (activeSection.value !== 'all') {
    docs = docs.filter(d => d.category === activeSection.value)
  }
  if (searchQuery.value.trim()) {
    const q = searchQuery.value.toLowerCase()
    docs = docs.filter(d =>
      d.name.toLowerCase().includes(q) ||
      (props.sections[d.category] ?? '').toLowerCase().includes(q) ||
      d.uploader.toLowerCase().includes(q)
    )
  }
  return docs
})

const sectionsWithFiles = computed(() => {
  return Object.values(props.sectionCounts ?? {}).filter(c => c > 0).length
})

// ── Upload Modal ───────────────────────────────────────────────────────────────
const uploadModal = reactive({
  show:     false,
  dragging: false,
  file:     null,
  fileMime: '',
  category: '',
  name:     '',
  loading:  false,
})

function openUploadModal(presetCategory = '') {
  uploadModal.show     = true
  uploadModal.category = presetCategory || ''
  uploadModal.name     = ''
  uploadModal.file     = null
  uploadModal.fileMime = ''
  uploadModal.loading  = false
}

function closeUploadModal() {
  uploadModal.show = false
  clearFile()
}

function handleFileSelect(e) {
  const file = e.target.files[0]
  if (file) setFile(file)
}

function handleDrop(e) {
  uploadModal.dragging = false
  const file = e.dataTransfer.files[0]
  if (file) setFile(file)
}

function setFile(file) {
  uploadModal.file     = file
  uploadModal.fileMime = file.type || guessMimeFromName(file.name)
}

function clearFile() {
  uploadModal.file     = null
  uploadModal.fileMime = ''
  if (fileInput.value) fileInput.value.value = ''
}

function guessMimeFromName(name) {
  const ext = name.split('.').pop().toLowerCase()
  const map = {
    xlsx: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    xls:  'application/vnd.ms-excel',
    csv:  'text/csv',
    pdf:  'application/pdf',
    doc:  'application/msword',
    docx: 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    ppt:  'application/vnd.ms-powerpoint',
    pptx: 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
    jpg:  'image/jpeg', jpeg: 'image/jpeg',
    png:  'image/png', gif: 'image/gif', webp: 'image/webp',
  }
  return map[ext] || 'application/octet-stream'
}

function submitUpload() {
  if (!uploadModal.file || !uploadModal.category || uploadModal.loading) return
  uploadModal.loading = true

  router.post(
    `/companies/${props.company.id}/data-room`,
    {
      file:     uploadModal.file,
      category: uploadModal.category,
      name:     uploadModal.name || '',
    },
    {
      forceFormData:  true,
      preserveScroll: true,
      onSuccess: () => {
        closeUploadModal()
      },
      onError: (errors) => {
        uploadModal.loading = false
        const msg = Object.values(errors)[0] ?? 'Upload failed. Please check file type and size.'
        alert(msg)
      },
      onFinish: () => {
        uploadModal.loading = false
      },
    }
  )
}

// ── Rename Modal ───────────────────────────────────────────────────────────────
const renameModal = reactive({
  show:    false,
  doc:     null,
  name:    '',
  loading: false,
})

function openRenameModal(doc) {
  renameModal.doc     = doc
  renameModal.name    = doc.name
  renameModal.loading = false
  renameModal.show    = true
}

function submitRename() {
  if (!renameModal.name.trim() || renameModal.loading) return
  renameModal.loading = true

  router.patch(
    `/companies/${props.company.id}/data-room/${renameModal.doc.id}/rename`,
    { name: renameModal.name.trim() },
    {
      onSuccess: () => { renameModal.show = false },
      onFinish:  () => { renameModal.loading = false },
    }
  )
}

// ── Delete Modal ───────────────────────────────────────────────────────────────
const deleteModal = reactive({ show: false, doc: null, loading: false })

function confirmDelete(doc) {
  deleteModal.doc     = doc
  deleteModal.loading = false
  deleteModal.show    = true
}

function executeDelete() {
  if (!deleteModal.doc || deleteModal.loading) return
  deleteModal.loading = true

  router.delete(
    `/companies/${props.company.id}/data-room/${deleteModal.doc.id}`,
    {
      onSuccess: () => { deleteModal.show = false },
      onFinish:  () => { deleteModal.loading = false },
    }
  )
}

// ── Display Helpers ────────────────────────────────────────────────────────────
function sectionIcon(key) {
  const map = {
    due_diligence:       '🔍',
    contracts_legal:     '📜',
    financial_documents: '💰',
    corporate_documents: '🏛️',
    operational:         '⚙️',
    other:               '📁',
  }
  return map[key] ?? '📄'
}

// the tone of a section: its icon when chosen and its tag ('' = no colour, for "other")
function sectionTone(key) {
  const map = {
    due_diligence:       'tone-violet',
    contracts_legal:     'tone-amber',
    financial_documents: 'tone-green',
    corporate_documents: 'tone-blue',
    operational:         'dr-orange',
    other:               '',
  }
  return map[key] ?? 'tone-blue'
}

function fileIconEmoji(mime) {
  if (!mime) return '📄'
  if (mime.includes('pdf'))        return '📕'
  if (mime.includes('sheet') || mime.includes('excel') || mime.includes('csv')) return '📗'
  // a PowerPoint type (…officedocument.presentationml…) also holds "document": it is checked first
  if (mime.includes('presentation') || mime.includes('powerpoint')) return '📙'
  if (mime.includes('word') || mime.includes('document')) return '📘'
  if (mime.includes('image'))      return '🖼️'
  return '📄'
}

// the tone of a file type: its top edge and its icon ('' = no colour)
function fileTone(mime) {
  if (!mime) return ''
  if (mime.includes('pdf'))        return 'tone-red'
  if (mime.includes('sheet') || mime.includes('excel') || mime.includes('csv')) return 'tone-green'
  if (mime.includes('presentation') || mime.includes('powerpoint')) return 'dr-orange'
  if (mime.includes('word') || mime.includes('document')) return 'tone-blue'
  if (mime.includes('image'))      return 'tone-violet'
  return ''
}

function fileTypeLabel(mime) {
  if (!mime) return 'File'
  if (mime.includes('pdf'))                 return 'PDF Document'
  if (mime.includes('sheet'))               return 'Excel Spreadsheet'
  if (mime.includes('excel'))               return 'Excel Spreadsheet'
  if (mime.includes('csv') || mime === 'text/plain') return 'CSV File'
  if (mime.includes('wordprocessingml'))    return 'Word Document'
  if (mime.includes('msword'))              return 'Word Document'
  if (mime.includes('presentationml'))      return 'PowerPoint'
  if (mime.includes('powerpoint'))          return 'PowerPoint'
  if (mime.includes('image'))               return 'Image'
  return 'File'
}

function formatDate(dateStr) {
  if (!dateStr) return '—'
  return new Date(dateStr).toLocaleDateString('en-US', { year: 'numeric', month: 'short', day: 'numeric' })
}

function formatFileSize(bytes) {
  if (!bytes) return ''
  if (bytes < 1024)       return bytes + ' B'
  if (bytes < 1048576)    return (bytes / 1024).toFixed(1) + ' KB'
  return (bytes / 1048576).toFixed(1) + ' MB'
}
</script>

<style scoped>
.dr-back {
  display: inline-block;
  margin-bottom: 4px;
  color: var(--mute);
}

.dr-back:hover {
  color: var(--ink);
}

/* there is no orange token: orange is amber and red mixed */
.dr-orange { --tone: color-mix(in srgb, var(--amber) 55%, var(--red)); }

.dr-stats {
  display: flex;
  gap: var(--s4);
  margin: 0;
}

.dr-stats div {
  display: flex;
  flex-direction: column;
  align-items: center;
}

.dr-stats dt {
  color: var(--mute);
  font-size: 11px;
  font-weight: 600;
  letter-spacing: 0.05em;
  text-transform: uppercase;
}

.dr-stats dd {
  margin: 0;
  font-size: 18px;
  font-weight: 700;
}

.dr-layout {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: var(--s4);
}

@media (min-width: 1024px) {
  .dr-layout {
    grid-template-columns: 256px minmax(0, 1fr);
    align-items: start;
  }

  .dr-side {
    position: sticky;
    top: var(--s4);
  }
}

.dr-side {
  margin-bottom: 0;
}

.dr-sections {
  display: grid;
  gap: 2px;
  margin-bottom: var(--s3);
}

.dr-sec {
  display: flex;
  align-items: center;
  gap: 10px;
  width: 100%;
  padding: 8px 10px;
  border: 0;
  border-radius: var(--r-sm);
  background: transparent;
  color: var(--mute);
  font: inherit;
  font-size: 13.5px;
  text-align: start;
  cursor: pointer;
}

.dr-sec:hover {
  background: var(--surface-2);
  color: var(--ink);
}

.dr-sec.on {
  background: var(--blue-soft);
  color: var(--blue-ink);
  font-weight: 600;
}

.dr-ic {
  display: flex;
  flex-shrink: 0;
  align-items: center;
  justify-content: center;
  width: 28px;
  height: 28px;
  border-radius: var(--r-sm);
  background: var(--surface-2);
}

.dr-sec.on .dr-ic {
  background: color-mix(in srgb, var(--tone, var(--line)) 22%, var(--card));
}

.dr-sec-name {
  flex: 1;
}

.dr-count {
  padding: 1px 8px;
  border-radius: 999px;
  background: var(--surface-3);
  color: var(--mute);
  font-size: 11.5px;
  font-weight: 700;
}

.dr-sec.on .dr-count {
  background: var(--blue);
  color: var(--card);
}

.dr-add {
  width: 100%;
  justify-content: center;
  border-style: dashed;
}

.dr-main {
  min-width: 0;
}

.dr-main-head {
  justify-content: space-between;
  flex-wrap: wrap;
  gap: var(--s3);
  margin-bottom: var(--s4);
}

.dr-head-ic {
  font-size: 24px;
}

.dr-search .inp {
  width: 240px;
}

.dr-empty {
  max-width: none;
  align-items: center;
  text-align: center;
}

.dr-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(min(100%, 240px), 1fr));
  gap: var(--s4);
}

/* a document card carries the tone of its file type on its top edge and its icon */
.dr-doc {
  display: flex;
  flex-direction: column;
  gap: var(--s3);
  margin-bottom: 0;
  border-top: 4px solid var(--tone, var(--line-2));
}

.dr-doc-head {
  display: flex;
  align-items: flex-start;
  gap: var(--s3);
}

.dr-file-ic {
  display: flex;
  flex-shrink: 0;
  align-items: center;
  justify-content: center;
  width: 44px;
  height: 44px;
  border-radius: var(--r-md);
  background: color-mix(in srgb, var(--tone, var(--line)) 16%, var(--card));
  font-size: 20px;
}

.dr-doc-title {
  min-width: 0;
}

.dr-doc-name {
  display: -webkit-box;
  overflow: hidden;
  -webkit-box-orient: vertical;
  -webkit-line-clamp: 2;
  overflow-wrap: anywhere;
}

/* a section without a tone of its own ("Other") is neutral: it must not take the tone of the card around it */
.dr-tag:not([class*="tone-"], .dr-orange) {
  --tone: var(--mute);
}

.dr-tag {
  align-self: flex-start;
  background: color-mix(in srgb, var(--tone, var(--line)) 14%, var(--card));
  color: color-mix(in srgb, var(--tone, var(--mute)) 65%, var(--ink));
}

.dr-meta {
  display: grid;
  flex: 1;
  gap: 2px;
  margin: 0;
  color: var(--mute);
  font-size: 12.5px;
}

.dr-meta dd {
  margin: 0;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.dr-actions {
  display: flex;
  align-items: center;
  gap: 6px;
  padding-top: var(--s2);
  border-top: 1px solid var(--line);
}

.dr-download {
  flex: 1;
  justify-content: center;
}

.dr-ic-btn {
  display: flex;
  flex-shrink: 0;
  align-items: center;
  justify-content: center;
  width: 30px;
  height: 30px;
  border: 1px solid var(--line);
  border-radius: var(--r-sm);
  background: var(--card);
  color: var(--mute);
  cursor: pointer;
}

.dr-ic-btn:hover {
  background: var(--amber-soft);
  color: var(--amber-ink);
}

.dr-ic-btn.dng:hover {
  background: var(--red-soft);
  color: var(--red-ink);
}

.dr-ic-btn svg {
  width: 15px;
  height: 15px;
  fill: none;
  stroke: currentColor;
  stroke-linecap: round;
  stroke-linejoin: round;
  stroke-width: 2;
}

/* the upload form */
.dr-form {
  display: grid;
  gap: var(--s4);
}

.fld-label {
  color: var(--ink);
  font-size: 12px;
  font-weight: 600;
}

.dr-drop {
  display: flex;
  flex-direction: column;
  gap: 6px;
  align-items: center;
  max-width: none;
  text-align: center;
  cursor: pointer;
}

.dr-drop.is-set {
  border-color: var(--green);
  background: color-mix(in srgb, var(--green) 6%, var(--card));
}

.dr-link {
  color: var(--blue-ink);
}

.dr-picked {
  justify-content: center;
  text-align: start;
}

.dr-picked-ic {
  font-size: 28px;
}

.dr-pick-sections {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: var(--s2);
}

.dr-pick-sections .btn {
  justify-content: flex-start;
  height: auto;
  min-height: 34px;
  white-space: normal;
  text-align: start;
}

.dr-name-box {
  margin: var(--s2) 0;
  padding: 8px 14px;
  overflow: hidden;
  border-radius: var(--r-sm);
  background: var(--surface-2);
  text-overflow: ellipsis;
  white-space: nowrap;
}
</style>
