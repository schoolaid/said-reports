// Textos propios de los reportes, todos bajo `saidReports.*`. `createReports` los suma al i18n de
// la app, así que la app no los copia.
import en from './en.json'
import es from './es.json'

export const reportsMessages: Record<'en' | 'es', Record<string, unknown>> = { en, es }
