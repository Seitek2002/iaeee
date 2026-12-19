import { FORM_ENDPOINT } from "@/shared/config";

/** Какая форма отправлена — от этого зависит тема письма (см. server/send.php). */
export type FormKind = "conference" | "contact" | "membership" | "subscribe";

export interface FormSubmission {
  /** Пары «подпись — значение» в том порядке, в каком они попадут в письмо. */
  fields: [label: string, value: string][];
  kind: FormKind;
  /** Адрес отправителя: на него секретариат ответит из почтового клиента. */
  replyTo: string;
}

/**
 * Отправляет заявку на почту Ассоциации через server/send.php.
 * Пустые значения в письмо не попадают. В демо-режиме (FORM_ENDPOINT не
 * задан) только имитирует задержку сети. Бросает ошибку, если письмо
 * не ушло: форма должна сохранить введённое и предложить написать напрямую.
 */
export async function submitForm(submission: FormSubmission): Promise<void> {
  const fields = submission.fields
    .map(([label, value]) => [label, value.trim()] as const)
    .filter(([, value]) => value !== "");

  if (!FORM_ENDPOINT) {
    await new Promise((r) => setTimeout(r, 700));
    return;
  }

  const res = await fetch(FORM_ENDPOINT, {
    method: "POST",
    headers: { "Content-Type": "application/json" },
    body: JSON.stringify({
      kind: submission.kind,
      replyTo: submission.replyTo.trim(),
      fields,
    }),
  });
  const data: unknown = await res.json().catch(() => null);
  if (!res.ok || (data as { ok?: boolean } | null)?.ok !== true) {
    throw new Error(`Форма не отправлена: HTTP ${res.status}`);
  }
}
