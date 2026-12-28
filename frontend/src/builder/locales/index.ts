// Textos del constructor de reportes (`saidReports.builder.*`). Usa además los comunes del núcleo.
import en from './en.json'
import es from './es.json'

export const builderMessages: Record<'en' | 'es', Record<string, unknown>> = { en, es }
