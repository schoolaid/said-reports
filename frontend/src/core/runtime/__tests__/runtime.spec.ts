// @vitest-environment jsdom
// Con jsdom: vue-i18n solo hace reactivos sus mensajes en el navegador.
import { afterEach, describe, expect, it, vi } from 'vitest'
import { createApp, defineComponent, h, nextTick } from 'vue'
import { createI18n, useI18n } from 'vue-i18n'
import { mount } from '@vue/test-utils'
import { createReports, useReportsConfig } from '../runtime'
import { installReportsForTest, resetReports } from '../testing'
import type { ReportsConfig, ReportsI18n } from '../types'

const minima = (over: Partial<ReportsConfig> = {}): ReportsConfig => ({
  http: () => {
    throw new Error('sin http')
  },
  i18n: createI18n({ legacy: false, locale: 'es', messages: { es: {}, en: {} } }),
  layout: defineComponent({ render: () => null }),
  usePageTitle: () => {},
  notify: { success: () => {}, error: () => {} },
  ...over
})

afterEach(() => resetReports())

describe('createReports', () => {
  it('sin createReports, usarlo lanza un error que dice qué falta', () => {
    expect(() => useReportsConfig()).toThrow(/createReports/)
  })

  it.each(['http', 'i18n', 'layout', 'usePageTitle', 'notify'] as const)('sin `%s`, el error lo nombra', (falta) => {
    const config = { ...minima(), [falta]: undefined } as unknown as ReportsConfig
    expect(() => createReports(config)).toThrow(`falta \`${falta}\``)
    expect(() => useReportsConfig()).toThrow(/createReports/)
  })

  it('los valores por defecto son es-GT, GTQ, sin iconos y sin carga automática', () => {
    createReports(minima())
    const config = useReportsConfig()
    expect(config.locale()).toBe('es-GT')
    expect(config.currency()).toEqual({ code: 'GTQ' })
    expect(config.translate('Ventas')).toBe('Ventas')
    expect(config.listIcons).toBe(false)
    expect(config.loadOnOpen).toBe(false)
    expect(config.showComponents).toEqual({})
    expect(config.categoryOrder).toEqual([])
    expect(config.builder).toBeUndefined()
  })

  it('una opción en `undefined` no tapa el valor por defecto', () => {
    createReports(minima({ locale: undefined }))
    expect(useReportsConfig().locale()).toBe('es-GT')
  })

  it('dentro de un componente entrega la configuración de su app', () => {
    let vista = ''
    const Prueba = defineComponent({
      setup() {
        vista = useReportsConfig().locale()
        return () => null
      }
    })
    mount(Prueba, { global: { plugins: [installReportsForTest({ locale: () => 'en-US' })] } })
    expect(vista).toBe('en-US')
  })

  it('`resetReports` no deja nada configurado', () => {
    createApp({}).use(installReportsForTest())
    resetReports()
    expect(() => useReportsConfig()).toThrow(/createReports/)
  })

  it('el http de prueba falla si nadie pasa el suyo', async () => {
    installReportsForTest()
    await expect(useReportsConfig().http().get('/x')).rejects.toThrow(/http/)
  })
})

describe.each([
  ['composición', false],
  ['legacy', true]
])('textos en una app vue-i18n en modo %s', (_modo, legacy) => {
  const appI18n = () =>
    createI18n({
      legacy: legacy as false,
      locale: 'es',
      fallbackLocale: 'es',
      missingWarn: false,
      fallbackWarn: false,
      messages: { es: { propia: 'de la app' } as Record<string, unknown>, en: {} as Record<string, unknown> }
    })

  type AppI18n = ReturnType<typeof appI18n>

  const cambiarIdioma = (i18n: AppI18n, idioma: 'es' | 'en') => {
    const global = i18n.global as unknown as { locale: string | { value: string } }
    if (typeof global.locale === 'string') global.locale = idioma
    else global.locale.value = idioma
  }

  const montar = (i18n: AppI18n) => {
    const pintado: string[] = []
    const Prueba = defineComponent({
      setup() {
        // En legacy se usa `$t`, que existe en las dos variantes.
        return { pintado }
      },
      render() {
        const texto = (this as unknown as { $t: (clave: string) => string }).$t('saidReports.searchReports')
        pintado.push(texto)
        return h('p', texto)
      }
    })
    const wrapper = mount(Prueba, {
      global: { plugins: [i18n, installReportsForTest({ i18n: i18n as unknown as ReportsI18n })] }
    })
    return { wrapper, pintado }
  }

  it('suma saidReports a es y en sin tocar las claves de la app', () => {
    const i18n = appI18n()
    createReports(minima({ i18n: i18n as unknown as ReportsI18n }))
    expect(i18n.global.t('saidReports.searchReports')).toBe('Buscar reportes...')
    expect(i18n.global.te('saidReports.searchReports', 'en')).toBe(true)
    expect(i18n.global.t('propia')).toBe('de la app')
  })

  it('como nadota: al instalar ganan los textos del paquete; lo que la app sume después, gana ella', async () => {
    const i18n = appI18n()
    i18n.global.mergeLocaleMessage('es', { saidReports: { searchReports: 'antes' } })
    const { wrapper } = montar(i18n)
    expect(wrapper.text()).toBe('Buscar reportes...')
    i18n.global.mergeLocaleMessage('es', { saidReports: { searchReports: 'después' } })
    await nextTick()
    expect(wrapper.text()).toBe('después')
  })

  it('sigue traduciendo si la app reemplaza sus mensajes y luego cambia de idioma', async () => {
    const i18n = appI18n()
    const { wrapper, pintado } = montar(i18n)
    i18n.global.setLocaleMessage('en', { otra: 'x' })
    cambiarIdioma(i18n, 'en')
    await nextTick()
    expect(wrapper.text()).toBe('Search reports...')
    expect(pintado).not.toContain('saidReports.searchReports')
    expect(i18n.global.te('otra', 'en')).toBe(true)
  })

  it('sigue traduciendo si la app reemplaza los mensajes del idioma en uso', async () => {
    const i18n = appI18n()
    const { wrapper, pintado } = montar(i18n)
    for (const vuelta of ['una', 'dos']) {
      i18n.global.setLocaleMessage('es', { otra: vuelta, saidReports: { yes: 'Claro' } })
      await nextTick()
      expect(wrapper.text()).toBe('Buscar reportes...')
      expect(i18n.global.t('otra')).toBe(vuelta)
      // Lo que la app trae en el reemplazo se respeta: solo se repone lo que falta.
      expect(i18n.global.t('saidReports.yes')).toBe('Claro')
    }
    expect(pintado).not.toContain('saidReports.searchReports')
  })

  it('tras `resetReports` deja de reponer textos', () => {
    const i18n = appI18n()
    createReports(minima({ i18n: i18n as unknown as ReportsI18n }))
    resetReports()
    i18n.global.setLocaleMessage('es', {})
    expect(i18n.global.te('saidReports.searchReports', 'es')).toBe(false)
  })

  it('reconfigurar suelta el i18n anterior', () => {
    const viejo = appI18n()
    createReports(minima({ i18n: viejo as unknown as ReportsI18n }))
    createReports(minima())
    const aviso = vi.spyOn(viejo.global, 'mergeLocaleMessage')
    viejo.global.setLocaleMessage('es', {})
    expect(aviso).not.toHaveBeenCalled()
  })
})

describe('installReportsForTest', () => {
  it('trae su propio i18n: basta un plugin para montar', () => {
    const Prueba = defineComponent({
      setup() {
        const { t } = useI18n()
        return () => h('p', t('saidReports.searchReports'))
      }
    })
    const wrapper = mount(Prueba, { global: { plugins: [installReportsForTest()] } })
    expect(wrapper.text()).toBe('Buscar reportes...')
  })
})
