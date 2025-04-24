# ✅ To Do App

Aplicação web para gestão de tarefas pessoais.  
Baseada no **Laravel 12 + Inertia + Vue 3 + Tailwind CSS**, com o visual inspirado nos componentes do **shadcn/ui**.  
Inclui funcionalidades modernas como **anexos em tarefas**, **calendário interativo** e **sugestões automáticas via IA (Claude)**.

---

## ✨ Funcionalidades

- 📝 **CRUD de Tarefas**  
  Criar, editar, marcar como concluídas e eliminar tarefas, com campos como notas, data, hora de início/fim e prioridade.


- 📎 **Anexos**  
  Possibilidade de associar múltiplos ficheiros a cada tarefa. Os anexos podem ser adquiridos ou eliminados facilmente.


- 📆 **Calendário Interativo**  
  Integração com o [FullCalendar](https://fullcalendar.io/) para visualização e gestão de tarefas por dia, semana ou mês.  
  Suporte a:
    - arrastar e largar tarefas para reagendar
    - redimensionar eventos
    - personalização por prioridade
    - modais com detalhes
  

- 🤖 **Sugestões Inteligentes de Atividades**  
  Geração de sugestões personalizadas com base em localização e interesses, usando a **API Claude da Anthropic**.  
  Permite adicionar essas sugestões como tarefas diretamente no sistema.
  As sugestões são tratadas no backend com cooldown por utilizador para evitar abusos.

---

- 💅 **Design Moderno**  
  Interface desenvolvida com **Vue 3**, **Tailwind CSS** e componentes do **shadcn/ui**, garantindo uma experiência fluída e responsiva.

---

## 🛠️ Tecnologias

| Backend       | Frontend        | Extras                  |
|---------------|-----------------|-------------------------|
| Laravel 12    | Vue 3 (via Inertia) | FullCalendar          |
| PHP 8.4       | TypeScript      | shadcn/ui (estilo UI)  |
| MySQL         | Tailwind CSS    | Claude AI API          |

---

## 🚀 Instalação

```bash
git clone https://github.com/SalavessaMotaInovCorp/To-Do.git
cd to-do-app

# Instalar dependências backend
composer install

# Instalar dependências frontend
npm install && npm run dev

# Configurar .env
cp .env.example .env
php artisan key:generate

# Migrar base de dados
php artisan migrate
```

---

## 📸 Screenshots

Páginas:

- Inicial:
![Screenshot](docs/images/1.jpg)


- Login:
  ![Screenshot](docs/images/2.jpg)


- Registo:
  ![Screenshot](docs/images/3.jpg)


- Home Page:
  ![Screenshot](docs/images/4.jpg)


- Adicionar nova tarefa:
  ![Screenshot](docs/images/5.jpg)


- Detalhes:
  ![Screenshot](docs/images/6.jpg)


- Edição:
  ![Screenshot](docs/images/7.jpg)


- Calendário:
  ![Screenshot](docs/images/8.jpg)


- Detalhes (via calendário):
  ![Screenshot](docs/images/9.jpg)


- Sugestões:
  ![Screenshot](docs/images/10.jpg)

---



## 📁 Estrutura de Pastas Relevante

```text
app/
├── Http/
│   ├── Controllers/
│   │   ├── Api/
│   │   │   └── SuggestionController.php
│   │   ├── Auth/
│   │   ├── Settings/
│   │   ├── Controller.php
│   │   ├── HomeController.php
│   │   └── TaskController.php
│   ├── Middleware/
│   └── Requests/
├── Models/
│   ├── Task.php
│   ├── TaskFile.php
│   └── User.php
└── Providers/


resources/
├── css/
├── js/
│   ├── components/
│   │   ├── Tasks/
│   │   │   ├── TaskChart.vue
│   │   │   ├── TaskDetails.vue
│   │   │   ├── TaskItem.vue
│   │   │   ├── TaskListPanel.vue
│   │   │   └── TaskCalendar.vue
│   │   └── ui/
│   ├── composables/
│   ├── layouts/
│   ├── lib/
│   ├── pages/
│   │   ├── auth/
│   │   ├── settings/
│   │   └── Tasks/
│   │   │   ├── Calendar.vue
│   │   │   ├── Create.vue
│   │   │   ├── Edit.vue
│   │   │   ├── Index.vue
│   │   │   └── Show.vue
│   │   ├── Dashboard.vue
│   │   └── Welcome.vue
│   ├── types/
│   ├── app.ts
│   └── ssr.ts
└── views/
```

---

## 👨‍💻 Autor

Projeto desenvolvido por Nuno Salavessa Mota.

---

