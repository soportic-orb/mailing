# Suport: safata unificada de tiquets

Les plataformes de Soportic (Emergencing, SysRevAI, Torns, Electia…) envien les
consultes de suport dels seus usuaris a Connecta, i l'equip les respon des d'una
sola safata: **Suport** (`/suport`).

## Com es connecta una plataforma

- Cada plataforma és un **projecte**. A *Sincronització › + API* es crea una
  clau (`mlg_…`) i a «Què pot fer aquesta clau» es marca **Suport** (i
  **Contactes** si la mateixa clau també envia contactes al mailing). Les claus
  antigues només tenen el permís de contactes.
- Opcionals a la mateixa connexió:
  - **Webhook**: Connecta hi fa un `POST` signat (`X-Connecta-Signature`,
    HMAC-SHA256 de `<timestamp>.<cos>` amb el secret `whsec_…`) quan l'equip
    respon (`ticket.replied`) o canvia l'estat (`ticket.status_changed`).
    Reintents al cap d'1, 5, 30, 120 i 720 minuts (`support_outbox`, cron).
  - **Pàgina del tiquet a la plataforma**: on porta el botó dels correus
    (`{id}`, `{reference}`). Si no n'hi ha, la pàgina pública `/s/{token}`.
- La guia per a qui programa la integració (o per a Claude Code) és pública:
  `/integration/support` (i `/integration/support.md`, a `llms.txt`). La font és
  `docs/integration-support.md`.

## La safata

- Hi surten els tiquets de tots els projectes que l'usuari pot veure (els
  administradors, tots). Vistes: Pendents (obert o en curs), Assignats a mi,
  Sense assignar, Esperant resposta, Tots; filtre per plataforma, estat i
  prioritat; cerca per referència (`S-00012`), assumpte, nom, correu o id.
- Ordre: prioritat (urgent, alta, normal) i després l'última activitat.
- Fitxa: conversa, adjunts, **notes internes** (només l'equip; mai a la persona,
  a l'API ni als webhooks), estat, prioritat, categoria, assignació, context que
  envia la plataforma i altres tiquets de la mateixa persona.
- Respondre posa el tiquet a «Esperant resposta» (o l'estat triat) i l'assigna a
  qui respon si no tenia ningú. Quan la persona torna a escriure, es reobre.
- Els resolts es tanquen sols al cap de 7 dies (configurable); els tancats
  s'esborren als 24 mesos amb els adjunts. `POST /api/v1/support/forget`
  esborra els d'una persona (baixa del compte, dret de supressió).
- Comptador al menú (tiquets oberts o en curs amb l'última paraula de la
  persona) i avís `support` a la campaneta i al mòbil: els tiquets nous, a
  tots els editors del projecte; les respostes, a qui el té assignat.

## Configuració per projecte (`/suport/configuracio`)

- Remitent dels correus (o el per defecte del projecte), acusament de recepció,
  respostes per correu (es poden desactivar si la plataforma ja avisa amb el
  webhook), signatura, adreces de l'equip que reben un correu per cada tiquet,
  dies per tancar els resolts i categories (`clau = Nom`).
- Els correus a la persona surten en el seu idioma (ca, es, gl, eu, en, fr).

## Dades

| Taula | Què hi ha |
|---|---|
| `support_tickets` | Un per consulta: projecte, connexió, persona (correu, nom, id a la plataforma, idioma), assumpte, categoria, prioritat, estat, assignació, marques de lectura, context |
| `support_messages` | La conversa (`requester`, `agent`, `system`), notes internes |
| `support_attachments` | Adjunts (imatges, PDF, text, CSV; 5 per missatge, 10 MB) a `storage/support/<uuid>/` |
| `support_projects` | Configuració de cada projecte (JSON) |
| `support_outbox` | Webhooks pendents i enviats (30 dies) |

## Migrar el suport propi d'una plataforma

Torns (FastAPI) i Electia (PHP) tenen helpdesk propi. Per passar-los a Connecta
cal, a cada plataforma: una clau amb permís de Suport, substituir les crides a
les taules pròpies per l'API (la guia ho explica pas a pas, amb la
correspondència de camps) i retirar-ne la safata d'agents. Les categories de
cada plataforma es poden crear amb les mateixes claus a la configuració.
