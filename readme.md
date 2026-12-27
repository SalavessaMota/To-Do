# To Do

Aplicação web para organizar tarefas pessoais: lista, calendário, lembretes e sugestões por IA.
Feita com **Laravel 12, Inertia, Vue 3, TypeScript e Tailwind CSS**.

![Página inicial da aplicação](docs/images/dashboard.png)

## Funcionalidades

- **Tarefas completas:** título, notas, data, horas de início e fim, prioridade, subtarefas, etiquetas com cor e anexos (guardados em disco privado e só acessíveis ao dono).
- **Ações rápidas:** concluir, passar as atrasadas para hoje e eliminar com "Anular". As tarefas eliminadas ficam 30 dias na reciclagem.
- **Pesquisa e filtros:** por título ou notas, estado, prioridade, etiqueta e dia.
- **Calendário interativo:** vistas de mês, semana, dia e lista ([FullCalendar](https://fullcalendar.io/)); arrastar para reagendar e exportação para `.ics`.
- **Tarefas que se repetem:** todos os dias, dias úteis, semanas, meses ou anos. Ao concluir uma, é criada a seguinte.
- **Lembretes:** por email e por notificação push, com a antecedência escolhida.
- **IA (Claude, da Anthropic):** criar uma tarefa a partir de uma frase ("Dentista amanhã às 15h") e receber sugestões de atividades para a sua cidade e interesses.
- **Aplicação instalável (PWA)**, com página própria quando não há ligação.
- **Tema claro e escuro**, e fuso horário por utilizador.
- **Contas:** registo com verificação de email obrigatória, recuperação de palavra-passe e limite de tentativas.

Os títulos, as notas e as subtarefas são guardados cifrados na base de dados.

## Tecnologias

| Back-end                   | Front-end                   | Outros                          |
| -------------------------- | --------------------------- | ------------------------------- |
| Laravel 12, PHP 8.4        | Vue 3 e TypeScript, Inertia | SDK oficial da Anthropic (PHP)  |
| SQLite (ou MySQL)          | Tailwind CSS, shadcn-vue    | Web Push (VAPID)                |
| Pest                       | FullCalendar, Chart.js      | GitHub Actions (lint e testes)  |

## Instalação

Requisitos: PHP 8.4 com a extensão GMP ou BCMath (para as notificações push), Composer e Node 20 ou superior.

```bash
git clone https://github.com/SalavessaMota/To-Do.git
cd To-Do

composer install
npm install

cp .env.example .env
php artisan key:generate

# Base de dados (SQLite por omissão)
touch database/database.sqlite
php artisan migrate

npm run build        # ou "npm run dev" durante o desenvolvimento
php artisan serve
```

Para ter um utilizador e tarefas de exemplo: `php artisan db:seed` (os dados estão em `database/seeders/DatabaseSeeder.php`; a palavra-passe é `password`).

### Configuração do `.env`

| Variável                                  | Para quê                                                                                                   |
| ----------------------------------------- | ---------------------------------------------------------------------------------------------------------- |
| `APP_URL`                                 | Endereço da aplicação. É usado nas ligações dos emails e das notificações.                                 |
| `ANTHROPIC_API_KEY`                       | Chave da [Claude Platform](https://platform.claude.com/). Sem ela, as funcionalidades de IA dão um aviso.  |
| `ANTHROPIC_MODEL`                         | Modelo usado (por omissão `claude-haiku-5-5`).                                                             |
| `ANTHROPIC_WEB_SEARCH`                    | Liga a pesquisa web nas sugestões de atividades.                                                           |
| `MAIL_*`                                  | Envio de emails. Com `MAIL_MAILER=log`, os emails (incluindo o de verificação) ficam em `storage/logs`.    |
| `VAPID_PUBLIC_KEY`, `VAPID_PRIVATE_KEY`   | Chaves das notificações push. Geram-se com `php artisan webpush:vapid`.                                    |
| `VAPID_SUBJECT`                           | Endereço do site ou um `mailto:` (obrigatório para Safari e iOS).                                          |
| `DB_*`                                    | Para usar MySQL em vez de SQLite.                                                                          |

No Windows, o `webpush:vapid` pode falhar por não encontrar a configuração do OpenSSL. Nesse caso, defina a variável de ambiente `OPENSSL_CONF` com o caminho do ficheiro `openssl.cnf` da instalação do PHP e volte a correr o comando.

### Lembretes e tarefas agendadas

Os lembretes e a limpeza da reciclagem dependem do agendador do Laravel:

```bash
# Em desenvolvimento
php artisan schedule:work

# Em produção (cron)
* * * * * cd /caminho/para/To-Do && php artisan schedule:run >> /dev/null 2>&1
```

Os lembretes são enviados na hora, sem fila, por isso não é preciso um worker. As notificações push exigem HTTPS (ou `localhost`).

## Testes e qualidade

```bash
php artisan test          # Pest; os testes nunca chamam a API da Anthropic
vendor/bin/pint --test    # estilo do PHP
npm run format:check      # Prettier
npm run lint:check        # ESLint
npm run types             # vue-tsc
```

As mesmas verificações correm no GitHub Actions, com os testes em SQLite e em MySQL.

## Capturas de ecrã

| Página pública                           | Início de sessão                      |
| ---------------------------------------- | ------------------------------------- |
| ![Página pública](docs/images/landing.png) | ![Início de sessão](docs/images/login.png) |

| Lista de tarefas                        | Formulário de tarefa                          |
| --------------------------------------- | --------------------------------------------- |
| ![Lista de tarefas](docs/images/tasks.png) | ![Formulário de tarefa](docs/images/task-form.png) |

| Calendário                              | Tema escuro                                   |
| --------------------------------------- | --------------------------------------------- |
| ![Calendário](docs/images/calendar.png) | ![Tema escuro](docs/images/dashboard-dark.png) |

No telemóvel:

<img src="docs/images/mobile.png" alt="Início no telemóvel" width="300">
