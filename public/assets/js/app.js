"use strict";

/* Máscara e validação de CPF */
function formatCpf(value) {
  const d = value.replace(/\D/g, "").slice(0, 11);

  return d
    .replace(/^(\d{3})(\d)/, "$1.$2")
    .replace(/^(\d{3})\.(\d{3})(\d)/, "$1.$2.$3")
    .replace(/\.(\d{3})(\d)/, ".$1-$2");
}

function isValidCpf(value) {
  const d = value.replace(/\D/g, "");

  if (!/^\d{11}$/.test(d) || /^(\d)\1{10}$/.test(d)) return false;

  for (let p = 9; p < 11; p++) {
    let sum = 0;

    for (let i = 0; i < p; i++) sum += Number(d[i]) * (p + 1 - i);

    if (((sum * 10) % 11) % 10 !== Number(d[p])) return false;
  }

  return true;
}

document.querySelectorAll("[data-cpf]").forEach((input) => {
  const update = () => {
    input.value = formatCpf(input.value);
    input.setCustomValidity(
      input.value.replace(/\D/g, "").length === 11 && !isValidCpf(input.value)
        ? "CPF inválido. Confira os números digitados."
        : ""
    );
  };

  input.addEventListener("input", update);
  update();
});

/* Mostrar ou ocultar senha */
document.querySelectorAll("[data-toggle-password]").forEach((button) => {
  const input = document.querySelector(button.dataset.togglePassword);
  const icon = button.querySelector("i");

  button.addEventListener("click", () => {
    const show = input.type === "password";

    input.type = show ? "text" : "password";
    button.setAttribute("aria-label", show ? "Ocultar senha" : "Mostrar senha");
    button.setAttribute("aria-pressed", String(show));
    icon.className = show ? "bi bi-eye-slash" : "bi bi-eye";
  });
});

/* Confirmação de senha */
document.querySelectorAll("[data-match]").forEach((input) => {
  const source = document.querySelector(input.dataset.match);
  const update = () =>
    input.setCustomValidity(
      input.value && input.value !== source.value
        ? "As senhas não são iguais."
        : ""
    );

  input.addEventListener("input", update);
  source.addEventListener("input", update);
});

/* Formulários: confirmação em modal e proteção contra envio duplo */
const confirmModalElement = document.getElementById("confirmModal");
let confirmedSubmit = false;

function askConfirmation(form, submitter, message) {
  const modal = bootstrap.Modal.getOrCreateInstance(confirmModalElement);
  const ok = document.getElementById("confirmModalOk");
  const proceed = () => {
    modal.hide();
    confirmedSubmit = true;
    form.requestSubmit(submitter || undefined);
  };

  document.getElementById("confirmModalText").textContent = message;
  ok.addEventListener("click", proceed, { once: true });
  confirmModalElement.addEventListener(
    "hidden.bs.modal",
    () => ok.removeEventListener("click", proceed),
    { once: true }
  );
  modal.show();
}

document.addEventListener("submit", (event) => {
  const form = event.target;
  const submitter = event.submitter;
  const message = submitter?.dataset.confirm || form.dataset.confirm;

  if (message && !confirmedSubmit) {
    event.preventDefault();
    askConfirmation(form, submitter, message);
    return;
  }

  confirmedSubmit = false;

  if (form.method !== "post") return;

  if (form.dataset.submitting) {
    event.preventDefault();
    return;
  }

  form.dataset.submitting = "true";

  // Fica para depois do envio: botão desativado não mandaria name/value.
  setTimeout(() => {
    form.querySelectorAll('button:not([type="button"])').forEach((button) => {
      button.disabled = true;
    });
    submitter?.classList.add("is-loading");
  });
});

// Ao voltar pelo histórico, a página restaurada precisa aceitar novo envio.
window.addEventListener("pageshow", (event) => {
  if (!event.persisted) return;

  document.querySelectorAll("form[data-submitting]").forEach((form) => {
    delete form.dataset.submitting;
    form.querySelectorAll('button:not([type="button"])').forEach((button) => {
      button.disabled = false;
      button.classList.remove("is-loading");
    });
  });
});

/* Busca e filtro em tabelas */
function applyTableFilter(tbody) {
  const search = document.querySelector(`[data-table-search="#${tbody.id}"]`);
  const status = document.querySelector(`[data-table-status="#${tbody.id}"]`);
  const term = (search?.value || "").trim().toLocaleLowerCase("pt-BR");
  const noResults = document.querySelector(`[data-table-empty="#${tbody.id}"]`);
  let visible = 0;

  tbody.querySelectorAll("tr[data-row]").forEach((row) => {
    const matches =
      row.textContent.toLocaleLowerCase("pt-BR").includes(term) &&
      (!status?.value || row.dataset.status === status.value);

    row.hidden = !matches;
    if (matches) visible++;
  });

  if (noResults) noResults.hidden = visible > 0 || !(term || status?.value);
}

document
  .querySelectorAll("[data-table-search], [data-table-status]")
  .forEach((control) => {
    const selector = control.dataset.tableSearch || control.dataset.tableStatus;
    const tbody = document.querySelector(selector);

    control.addEventListener("input", () => applyTableFilter(tbody));
  });

/* Atualização automática de trechos da página */
document.querySelectorAll("[data-live-refresh]").forEach((region) => {
  const stamp = document.querySelector("[data-live-stamp]");
  let lastHtml = null;
  let updating = false;

  async function refresh() {
    if (updating || document.hidden) return;

    // Não troca o conteúdo enquanto a pessoa interage com ele.
    if (region.contains(document.activeElement)) return;
    if (document.querySelector(".modal.show")) return;

    updating = true;

    try {
      const response = await fetch(window.location.href, {
        cache: "no-store",
        headers: { "X-Requested-With": "XMLHttpRequest" },
      });

      // Sessão expirada: o servidor redireciona para o login.
      if (response.redirected && response.url.includes("login.php")) {
        window.location.reload();
        return;
      }

      if (!response.ok) return;

      const parsed = new DOMParser().parseFromString(
        await response.text(),
        "text/html"
      );
      const updated = parsed.getElementById(region.id);

      if (updated && updated.innerHTML !== lastHtml) {
        lastHtml = updated.innerHTML;
        region.innerHTML = updated.innerHTML;

        if (region.tagName === "TBODY") applyTableFilter(region);
      }

      if (stamp) {
        stamp.textContent = new Date().toLocaleTimeString("pt-BR");
      }
    } catch (error) {
      console.warn("Não foi possível atualizar os dados da página.", error);
    } finally {
      updating = false;
    }
  }

  window.setInterval(refresh, Number(region.dataset.liveRefresh) || 3000);
  document.addEventListener("visibilitychange", refresh);
});

/* Abas: abre pelo endereço e mantém a aba atual ao recarregar */
function showTabFromHash() {
  const button = document.querySelector(
    `[data-bs-toggle="tab"][data-bs-target="${CSS.escape(
      window.location.hash
    )}-pane"]`
  );

  if (window.location.hash && button) {
    bootstrap.Tab.getOrCreateInstance(button).show();
  }
}

showTabFromHash();
window.addEventListener("hashchange", showTabFromHash);

document.querySelectorAll('[data-bs-toggle="tab"]').forEach((button) => {
  button.addEventListener("shown.bs.tab", () => {
    const hash = button.dataset.bsTarget.replace(/-pane$/, "");

    history.replaceState(null, "", hash);
  });
});

/* Minutos: mostra o equivalente em horas enquanto a pessoa digita */
document.querySelectorAll("[data-minutes-output]").forEach((input) => {
  const output = document.querySelector(input.dataset.minutesOutput);
  const hint = output.textContent;
  const update = () => {
    const total = Number(input.value);

    if (!total || total < 0) {
      output.textContent = hint;
      return;
    }

    const hours = Math.floor(total / 60);
    const minutes = String(total % 60).padStart(2, "0");

    output.textContent = `Equivale a ${hours}h${minutes}.`;
  };

  input.addEventListener("input", update);
  update();
});

/* Período: a data final acompanha a data inicial */
document.querySelectorAll("[data-range-end]").forEach((start) => {
  const end = document.querySelector(start.dataset.rangeEnd);
  const update = () => {
    end.min = start.value;
    if (end.value && end.value < start.value) end.value = start.value;
  };

  start.addEventListener("change", update);
  update();
});
