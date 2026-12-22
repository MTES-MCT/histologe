<template>
  <FullCalendar ref="calendar" :options="calendarOptions" />
  <CalendarEventPopover
    v-if="selectedEvent"
    :key="selectedEvent.key"
    :event="selectedEvent.event"
    :anchor="selectedEvent.anchor"
    :auto-focus="selectedEvent.autoFocus"
    @close="closeEventPopover"
  />
</template>

<script setup lang="ts">
import { nextTick, reactive, shallowRef, useTemplateRef, watch } from 'vue'
import FullCalendar from '@fullcalendar/vue3'
import type {
  CalendarOptions,
  DatesSetInfo,
  EventApi,
  EventClickInfo,
  EventDisplayInfo,
  MountInfo,
} from '@fullcalendar/vue3'
import themePlugin from '@fullcalendar/vue3/themes/classic'
import dayGridPlugin from '@fullcalendar/vue3/daygrid'
import listPlugin from '@fullcalendar/vue3/list'
import frLocale from '@fullcalendar/vue3/locales/fr'
import { dsfrOptions } from '../services/fullCalendarDsfrOptions'
import { store } from '../composables/useCalendarStore'
import { useCalendarEvents } from '../composables/useCalendarEvents'
import CalendarEventPopover from './CalendarEventPopover.vue'

interface SelectedEvent {
  key: number
  event: EventApi
  anchor: HTMLElement
  autoFocus: boolean
}

const calendar = useTemplateRef<InstanceType<typeof FullCalendar>>('calendar')
const { fetchCalendarEvents } = useCalendarEvents()

// Événement dont la popup de détail est ouverte
// (shallowRef : les objets FullCalendar n'ont pas à être rendus réactifs en profondeur)
const selectedEvent = shallowRef<SelectedEvent | null>(null)
let selectionKey = 0
let pendingEventId: string | null = store.props.initialEventId

// Vues pour lesquelles le numéro de semaine est affiché dans la barre d'outils
const WEEK_VIEWS = ['dayGridWeek', 'listWeek']

/**
 * Construit le badge du numéro de semaine (vide hors vues semaine)
 */
const buildWeekBadge = (info: DatesSetInfo): string => {
  if (!WEEK_VIEWS.includes(info.view.type)) {
    return ''
  }

  const weekLabel = info.view.calendar.formatDate(info.view.currentStart, { week: 'long' })
  return `<p class="fr-badge calendar-app__week-badge">${weekLabel}</p>`
}

const closeEventPopover = (): void => {
  selectedEvent.value = null
}

const openEventPopover = (event: EventApi, anchor: HTMLElement, autoFocus = true): void => {
  selectionKey++
  selectedEvent.value = {
    key: selectionKey,
    event,
    anchor,
    autoFocus,
  }
}

const onDatesSet = (info: DatesSetInfo): void => {
  closeEventPopover()
  calendarOptions.toolbarElements = {
    ...calendarOptions.toolbarElements,
    weekBadge: { html: buildWeekBadge(info) },
  }
}

const getEventAnchor = (eventElement: HTMLElement): HTMLElement => {
  const morePopover = eventElement.closest<HTMLElement>('.calendar-app__popover')
  if (!morePopover) {
    return eventElement
  }

  const moreLink = document.querySelector<HTMLElement>(`[aria-controls="${morePopover.id}"]`)
  // FullCalendar ferme sa popup sur la touche Échap
  document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape' }))
  return moreLink ?? eventElement
}

const onEventClick = (info: EventClickInfo): void => {
  if (info.view.type.startsWith('list')) {
    return
  }

  info.jsEvent.preventDefault()
  pendingEventId = null
  openEventPopover(info.event, getEventAnchor(info.el))
}

const onEventDidMount = (info: MountInfo<EventDisplayInfo>): void => {
  if (!pendingEventId || info.event.id !== pendingEventId) {
    return
  }

  pendingEventId = null
  openEventPopover(info.event, info.el, false)
}

/**
 * Fallback si l'événement demandé par URL est masqué derrière "+ x autres"
 * (eventDidMount n'est alors pas appelé par FullCalendar)
 */
const onEventsSet = (events: EventApi[]): void => {
  if (!pendingEventId) {
    return
  }

  const targetEvent = events.find((event) => event.id === pendingEventId)
  if (!targetEvent) {
    return
  }

  void nextTick(() => {
    if (!pendingEventId || !targetEvent.startStr) {
      return
    }
    const dateStr = targetEvent.startStr.slice(0, 10)
    const anchor =
      document.querySelector<HTMLElement>(`[data-date="${dateStr}"] .calendar-app__more-link`) ??
      document.querySelector<HTMLElement>(`[data-date="${dateStr}"]`)
    if (anchor) {
      pendingEventId = null
      openEventPopover(targetEvent, anchor, false)
    }
  })
}

// Options du calendrier (réactives pour mettre à jour le badge de semaine)
const calendarOptions: CalendarOptions = reactive({
  ...dsfrOptions,
  plugins: [themePlugin, dayGridPlugin, listPlugin],
  initialView: store.props.initialView,
  initialDate: store.props.initialDate ?? undefined,
  locale: frLocale,
  // Chargés par FullCalendar pour la période affichée (jours des mois voisins compris)
  events: fetchCalendarEvents,
  hiddenDays: [0],
  headerToolbar: {
    left: 'prev next title weekBadge',
    center: '',
    right: 'viewLabel dayGridMonth,dayGridWeek,listWeek',
  },
  // Éléments personnalisés utilisables dans headerToolbar
  toolbarElements: {
    viewLabel: 'Affichage :',
    weekBadge: { html: '' },
  },
  // Surcharge du libellé "Planning" de la locale fr
  listText: 'Liste',
  datesSet: onDatesSet,
  eventClick: onEventClick,
  eventDidMount: onEventDidMount,
  eventsSet: onEventsSet,
})

// Recharge les événements quand les filtres changent
watch(
  () => store.state.filters,
  () => {
    pendingEventId = null
    closeEventPopover()
    calendar.value?.getApi().refetchEvents()
  },
  { deep: true }
)
</script>
