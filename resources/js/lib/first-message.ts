/**
 * Carries the first message from the new chat screen to the chat it creates,
 * where it is sent so that the reply can stream.
 */
let waiting: string | null = null;

export function holdFirstMessage(message: string | null) {
    waiting = message;
}

export function takeFirstMessage(): string | null {
    const message = waiting;
    waiting = null;

    return message;
}
