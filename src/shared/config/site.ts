// Константы, которые нужны клиентским компонентам (шапка, подвал, формы)
// синхронно — без похода в API.
export const SITE = {
  name: "МАЭСС",
  nameEn: "IAEEE",
  // Неразрывный пробел: предлог «по» не повисает в конце строки.
  fullName:
    "Международная ассоциация экспертов по\u00a0сейсмостойкому строительству",
  fullNameKy:
    "Сейсмотуруктуу курулуш боюнча эксперттердин эл аралык ассоциациясы",
  fullNameEn: "International Association of Experts on Earthquake Engineering",
  email: "seismokg@mail.ru",
  phone: "+996 705 90 89 41",
  phoneHref: "tel:+996705908941",
  whatsappHref: "https://wa.me/996705908941",
  address: "Бишкек, мкр. Джал-29, д. 4/1",
  addressFull: "Кыргызская Республика, 720038, г. Бишкек, мкр. Джал-29, д. 4/1",
  mapHref: "https://2gis.kg/bishkek/search/%D0%94%D0%B6%D0%B0%D0%BB-29%204%2F1",
  conferenceSite: "https://icee.kg/",
  founded: 2016,
} as const;

/**
 * Адрес обработчика форм (server/send.php на хостинге). Задаётся при сборке
 * для хостинга: npm run build:hosting. Пустой — демо-режим (dev, GitHub
 * Pages): формы имитируют отправку, на страницах видны пометки «демо».
 */
export const FORM_ENDPOINT = process.env.NEXT_PUBLIC_FORM_ENDPOINT ?? "";
export const IS_DEMO = FORM_ENDPOINT === "";
