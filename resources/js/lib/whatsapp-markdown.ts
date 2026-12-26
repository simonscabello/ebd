/**
 * No WhatsApp, *texto* é negrito; em Markdown seria itálico. Converte o texto
 * colado, menos quando ele já usa ** (aí já é Markdown). O _itálico_ é igual.
 */
export function whatsappToMarkdown(text: string): string {
    return text.includes('**')
        ? text
        : text.replace(
              /(^|[^*\w])\*([^\s*](?:[^*\n]*[^\s*])?)\*(?![*\w])/gm,
              '$1**$2**',
          );
}
