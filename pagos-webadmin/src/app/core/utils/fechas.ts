const PATRON_FECHA = /^(\d{4})-(\d{2})-(\d{2}) (\d{2}):(\d{2})/;

const formato = new Intl.DateTimeFormat('es-PE', {
  day: 'numeric',
  month: 'short',
  year: 'numeric',
  hour: '2-digit',
  minute: '2-digit',
  hour12: false,
  timeZone: 'UTC',
});

export function formatearFecha(texto: string | null | undefined): string {
  const partes = PATRON_FECHA.exec(texto ?? '');
  if (!partes) return '';
  const [, anio, mes, dia, hora, minuto] = partes.map(Number);
  return formato.format(new Date(Date.UTC(anio, mes - 1, dia, hora, minuto)));
}
