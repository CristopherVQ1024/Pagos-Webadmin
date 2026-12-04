const segmentador = new Intl.Segmenter('es', { granularity: 'grapheme' });

function primerGrafema(texto: string): string {
  const [primero] = segmentador.segment(texto);
  return primero?.segment.toLocaleUpperCase('es') ?? '';
}

export function iniciales(nombre: string | null | undefined): string {
  const palabras = (nombre ?? '').trim().split(/\s+/).filter(Boolean);
  if (palabras.length === 0) return '?';
  if (palabras.length === 1) return primerGrafema(palabras[0]);
  return primerGrafema(palabras[0]) + primerGrafema(palabras[palabras.length - 1]);
}
