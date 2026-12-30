// Quién más tiene abierto el mismo registro y qué acaba de guardar, por un canal de
// presencia de Reverb. Sin conexión no se ve nada de esto, y al guardar se pregunta igual.
document.addEventListener('alpine:init', () => {
    Alpine.data('sharedEditing', ({ channel, me, locale, texts, fields }) => ({
        texts,
        people: [],
        saved: null,
        stopWatching: null,

        init() {
            if (!channel || !window.Echo) return;

            const others = (all) => all.filter((person) => person.id !== me);

            // Al cortarse nadie avisa de quién se va. Al volver, `here` las trae otra vez.
            this.stopWatching = window.Echo.connector.onConnectionChange((status) => {
                if (status !== 'connected') this.people = [];
            });

            window.Echo.join(channel)
                .here((all) => (this.people = others(all)))
                .joining((person) => (this.people = others([...this.people.filter(({ id }) => id !== person.id), person])))
                .leaving((person) => (this.people = this.people.filter(({ id }) => id !== person.id)))
                .listen('.record-saved', ({ by, fields: changed }) => {
                    const before = this.saved?.by.id === by.id ? this.saved.fields : [];
                    this.saved = { by, fields: [...new Set([...before, ...changed])] };
                });
        },

        destroy() {
            this.stopWatching?.();
            if (channel) window.Echo?.leave(channel);
        },

        get savedText() {
            if (!this.saved) return '';

            const names = this.saved.fields.map((field) => fields[field] ?? field);
            const list = new Intl.ListFormat(locale, { type: 'conjunction' }).format(names);
            const text = this.saved.by.id === me ? texts.saved_by_me : texts.saved;

            // Con función: un nombre con `$` no se toma como patrón.
            return text.replace(':name', () => this.saved.by.name).replace(':fields', () => list);
        },
    }));
});
