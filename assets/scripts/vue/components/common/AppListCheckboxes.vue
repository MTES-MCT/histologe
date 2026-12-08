<template>
  <div class="app-list-checkboxes" :class="containerClass" ref="container">
    <div class="fr-input-group"
        @keydown.esc="onEscKeyPressed"
        @focusout="onFocusOut"
        >
      <span class="fr-label" :id="labelId">
        <slot name="label"></slot>
      </span>
      <div class="fr-select-group">
        <button type="button"
          ref="toggle"
          :class="['fr-select', 'app-list-checkboxes-display', iconClass]"
          :aria-labelledby="labelId + ' ' + displayTextId"
          :aria-expanded="isOpen"
          :aria-controls="listId"
          @click="isOpen = !isOpen"
        >
          <span :id="displayTextId" class="app-list-checkboxes-text">
            {{ displayText || placeholder }}
          </span>
          <span class="fr-icon-arrow-down-s-line app-list-checkboxes-icon" aria-hidden="true"></span>
        </button>

        <div
          :id="listId"
          class="fr-grid-row fr-background--white fr-checkboxes-list"
          v-show="isOpen"
          >
          <div role="group"
            :aria-labelledby="labelId"
            class="fr-col-12 fr-p-3v"
            >
            <fieldset v-for="(group, groupIndex) in optionGroups"
              :key="groupIndex"
              class="fr-fieldset"
              >
              <legend v-if="group.title" class="fr-mb-2v"
                >{{ group.title }}</legend>
              <div
                v-for="option in group.options"
                :key="option.Id"
                class="fr-fieldset__element fr-mb-2v"
                >
                <div class="fr-checkbox-group">
                  <input
                    type="checkbox"
                    :id="`${id}-${option.Id}`"
                    :value="option.Id"
                    v-model="selectedValues"
                    @change="onCheckboxChange"
                  />
                  <label class="fr-label" :for="`${id}-${option.Id}`">
                    {{ option.Text }}
                  </label>
                </div>
              </div>
              <hr v-if="groupIndex < optionGroups.length - 1" class="fr-my-2w fr-pb-1v" />
            </fieldset>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>

<script lang="ts">
import { defineComponent, type PropType } from 'vue'
import type { CheckboxGroup } from './AppListCheckboxes.types'

export default defineComponent({
  name: 'AppListCheckboxes',
  emits: ['update:modelValue'],
  props: {
    id: { type: String, required: true },
    modelValue: {
      type: Array as PropType<string[]>,
      default: () => []
    },
    optionGroups: {
      type: Array as PropType<CheckboxGroup[]>,
      required: true
    },
    placeholder: {
      type: String,
      default: 'Sélectionner des options'
    },
    containerClass: {
      type: String,
      default: ''
    },
    iconClass: {
      type: String,
      default: ''
    },
    reset: {
      type: Boolean,
      default: false
    }
  },
  data() {
    return {
      isOpen: false,
      selectedValues: [...this.modelValue] as string[]
    }
  },
  computed: {
    displayText(): string {
      const count = this.selectedValues.length
      if (count === 0) {
        return ''
      }
      return count === 1 ? '1 option sélectionnée' : `${count} options sélectionnées`
    },
    listId() {
      return `checkboxes-list-${this.id}`
    },
    labelId() {
      return `checkboxes-list-${this.id}-label`
    },
    displayTextId() {
      return `checkboxes-list-${this.id}-display-text`
    }
  },
  watch: {
    reset() {
      this.resetData()
    },
    modelValue(newValue: string[]) {
      this.selectedValues = [...newValue]
    },
    isOpen(open: boolean) {
      if (open) {
        document.addEventListener('click', this.handleClickOutside)
      } else {
        document.removeEventListener('click', this.handleClickOutside)
      }
    }
  },
  beforeUnmount() {
    document.removeEventListener('click', this.handleClickOutside)
  },
  methods: {
    onCheckboxChange() {
      this.$emit('update:modelValue', this.selectedValues)
    },
    resetData() {
      this.selectedValues = []
      this.isOpen = false
      this.$emit('update:modelValue', this.selectedValues)
    },
    // Gestion du clic en dehors du composant
    handleClickOutside(event: MouseEvent) {
      const container = this.$refs.container as HTMLElement
      if (container && !container.contains(event.target as Node)) {
        this.isOpen = false
      }
    },
    // Gestion clavier de la touche Echap
    onEscKeyPressed(event: KeyboardEvent) {
      if (!this.isOpen) return
      event.stopPropagation()
      this.isOpen = false
      ;(this.$refs.toggle as HTMLButtonElement).focus()
    },
    // Gestion clavier de la fermeture de la liste quand on arrive à la fin des checkboxes
    onFocusOut(event: FocusEvent) {
      const next = event.relatedTarget as Node | null
      if (next === null) {
        return
      }
      const container = this.$refs.container as HTMLElement
      if (!container.contains(next)) {
        this.isOpen = false
      }
    }
  }
})
</script>

<style scoped>
.app-list-checkboxes {
  position: relative;
  width: 100%;
}

.app-list-checkboxes .fr-select-group {
  margin-bottom: 0px;
  position: relative;
}

.app-list-checkboxes-display {
  position: relative;
  display: flex;
  align-items: center;
  justify-content: space-between;

  width: 100%;
  font: inherit;
  text-align: left;
  border: none;
  min-height: 2.5rem;
  margin-top: 0.5rem;
  padding: 0.5rem 3rem 0.5rem 1rem;
  background-color: #eeeeee;
  cursor: pointer;
  transition: border-color 0.2s;
}

.app-list-checkboxes-text {
  flex: 1;
  color: var(--text-default-grey);
}

.app-list-checkboxes-icon {
  position: absolute;
  right: 1rem;
  top: 50%;
  transform: translateY(-50%);
  pointer-events: none;
}
.app-list-checkboxes-icon:before {
  font-size: 1rem;
  --icon-size: 1rem;
}

.fr-checkboxes-list {
  position: absolute;
  top: 100%;
  left: 0;
  width: 100%;
  z-index: 1;
  max-height: 400px;
  overflow-y: auto;
  box-shadow: 0 2px 8px rgba(0, 0, 0, 0.15);
}

.fr-checkbox-group {
  display: flex;
  align-items: center;
  gap: 0.5rem;
}

.fr-checkbox-group input[type="checkbox"] {
  margin: 0;
}

.fr-checkbox-group label {
  margin: 0;
  cursor: pointer;
}

.app-list-checkboxes.label-on-left .fr-select-group {
  flex: 1;
  min-width: 0;
}

.app-list-checkboxes.label-on-left > .fr-input-group {
  display: flex;
  align-items: center;
  gap: 0.75rem;
}

.app-list-checkboxes.label-on-left > .fr-input-group > .fr-label {
  flex-shrink: 0;
}

.app-list-checkboxes.label-on-left .app-list-checkboxes-display {
  margin-top: 0;
}
</style>
