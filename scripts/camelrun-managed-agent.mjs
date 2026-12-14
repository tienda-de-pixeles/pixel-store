#!/usr/bin/env node
/**
 * Prueba de humo de la integracion camelRun (Claude Managed Agents).
 *
 * Usa el SDK oficial de Anthropic (@anthropic-ai/sdk) con la baseURL de camelRun
 * y una clave de tenant en CAMELRUN_API_KEY. Crea un entorno cloud, un agente y
 * una sesion; envia un mensaje y exige respuesta del agente (agent.message) y
 * cierre limpio (session.status_idle sin session.error); despues hace una
 * pregunta de seguimiento en la misma sesion para comprobar el contexto.
 *
 * Uso:  $env:CAMELRUN_API_KEY = 'cr_live_...'; node scripts/camelrun-managed-agent.mjs
 * Docs: https://github.com/qaml-ai/run/blob/main/v2/docs/compat/anthropic-managed-agents.md
 */
import Anthropic from '@anthropic-ai/sdk';

// Sin /v1: el SDK agrega /v1 y camelRun sirve /anthropic/v1/*.
const BASE_URL = 'https://run.camelai.com/anthropic';
// El modelo lo sigue sirviendo Claude; camelRun solo cambia la URL y la clave.
const MODEL = 'claude-sonnet-5-5';
// Tope por turno: si el agente no cierra el turno, la prueba falla.
const TURN_TIMEOUT_MS = 180000;

const apiKey = process.env.CAMELRUN_API_KEY;

if (!apiKey) {
    console.error('Falta CAMELRUN_API_KEY: exporta la clave de tenant (cr_live_...) de camelRun.');
    process.exit(1);
}

const client = new Anthropic({ baseURL: BASE_URL, apiKey, maxRetries: 2 });

function textOf(message) {
    return message.content
        .filter((block) => block.type === 'text')
        .map((block) => block.text)
        .join('')
        .trim();
}

// Un turno completo: abre el stream, envia el mensaje y espera el idle del turno.
async function runTurn(sessionId, text) {
    const stream = await client.beta.sessions.events.stream(sessionId, {
        event_deltas: ['agent.message'],
    });

    const timer = setTimeout(() => stream.controller.abort(), TURN_TIMEOUT_MS);
    const replies = [];
    let idle = null;
    let failure = null;

    try {
        // El stream se abre antes de enviar para no perder ningun evento.
        await client.beta.sessions.events.send(sessionId, {
            events: [{ type: 'user.message', content: [{ type: 'text', text }] }],
        });

        for await (const event of stream) {
            if (event.type === 'agent.message') {
                replies.push(textOf(event));
            } else if (event.type === 'session.error') {
                failure = event;
                break;
            } else if (event.type === 'session.status_idle') {
                idle = event;
                break;
            }
        }
    } finally {
        clearTimeout(timer);
        stream.controller.abort();
    }

    if (failure) {
        const error = failure.error ?? {};
        throw new Error(`camelRun devolvio session.error: ${error.message ?? error.type ?? 'sin detalle'}`);
    }

    if (!idle) {
        throw new Error('La sesion no llego a session.status_idle: timeout o stream cortado.');
    }

    const reply = replies.join('\n').trim();

    if (reply === '') {
        throw new Error('El turno cerro sin agent.message: el agente no respondio.');
    }

    return { reply, stopReason: idle.stop_reason?.type ?? 'desconocido' };
}

function assertCleanTurn(label, turn) {
    if (turn.stopReason !== 'end_turn') {
        throw new Error(`${label}: el turno termino en "${turn.stopReason}", se esperaba end_turn.`);
    }
}

async function main() {
    const suffix = Date.now();

    const environment = await client.beta.environments.create({
        name: `pixel-store-camelrun-${suffix}`,
        config: { type: 'cloud' },
    });

    const agent = await client.beta.agents.create({
        name: `Pixel Store smoke ${suffix}`,
        model: MODEL,
        tools: [{ type: 'agent_toolset_20260401' }],
    });

    const session = await client.beta.sessions.create({
        agent: agent.id,
        environment_id: environment.id,
    });

    console.log(`entorno: ${environment.id}`);
    console.log(`agente:  ${agent.id}`);
    console.log(`sesion:  ${session.id}`);

    const first = await runTurn(
        session.id,
        'Responde solo con la palabra PIXEL, sin puntuacion ni explicacion.',
    );
    assertCleanTurn('mensaje inicial', first);
    console.log(`\n[1] agente: ${first.reply}`);

    const second = await runTurn(
        session.id,
        'Que palabra te pedi responder antes? Devuelvela sola.',
    );
    assertCleanTurn('seguimiento', second);
    console.log(`[2] agente: ${second.reply}\n`);

    if (!second.reply.toUpperCase().includes('PIXEL')) {
        throw new Error('El seguimiento no recordo el contexto de la sesion: no aparece PIXEL.');
    }

    console.log('OK: camelRun respondio el mensaje inicial y el seguimiento en la misma sesion.');
}

main().catch((error) => {
    console.error(`FALLO: ${error.message}`);
    process.exit(1);
});