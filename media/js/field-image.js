/**
 * Collector — champ Image : envoi d'une photo depuis le formulaire d'un objet.
 *
 * La photo est envoyée dès qu'elle est choisie ; le champ du formulaire reçoit son chemin sur le serveur.
 * Une grande photo est réduite dans le navigateur avant l'envoi (plus rapide, et sous la limite du serveur).
 *
 * @copyright  Copyright (C) 2010 - 2026 Philippe Ousset. All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
(() => {
  'use strict';

  const MAX_SIDE = 2000;
  const MAX_WEIGHT = 1500000;

  const shrink = async (file) => {
    if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type)) {
      return file;
    }

    try {
      const bitmap = await createImageBitmap(file);
      const ratio = Math.min(1, MAX_SIDE / Math.max(bitmap.width, bitmap.height));

      if (ratio === 1 && file.size <= MAX_WEIGHT) {
        return file;
      }

      const canvas = document.createElement('canvas');
      canvas.width = Math.round(bitmap.width * ratio);
      canvas.height = Math.round(bitmap.height * ratio);
      canvas.getContext('2d').drawImage(bitmap, 0, 0, canvas.width, canvas.height);
      const blob = await new Promise((resolve) => { canvas.toBlob(resolve, file.type, 0.9); });

      return blob && blob.size < file.size ? blob : file;
    } catch (e) {
      return file; // image que le navigateur ne sait pas lire : le serveur décidera
    }
  };

  const setup = (box) => {
    const role = (name) => box.querySelector(`[data-role="${name}"]`);
    const input = box.querySelector('input[name]');
    const file = role('file');
    const preview = role('preview');
    const choose = role('choose');
    const remove = role('remove');
    const status = role('status');
    const texts = JSON.parse(box.dataset.texts);
    let sending = false;

    const say = (text, isError = false) => {
      status.textContent = text;
      status.classList.toggle('text-danger', isError);
    };

    const show = (path, url) => {
      input.value = path;
      input.dispatchEvent(new Event('change', { bubbles: true }));
      preview.hidden = !url;
      preview.src = url;
      remove.hidden = !path;
      role('label').textContent = path ? texts.change : texts.choose;
    };

    const request = async (action, photo, name) => {
      const data = new FormData();
      data.append('field', box.dataset.field);
      data.append('item', box.dataset.item);
      data.append('action', action);
      data.append('previous', input.value);
      data.append(box.dataset.token, '1');

      if (photo) {
        data.append('file', photo, name);
      }

      const response = await fetch(box.dataset.url, { method: 'POST', body: data, credentials: 'same-origin' });
      const json = await response.json().catch(() => null);

      if (!json || !json.success) {
        throw new Error((json && json.message) || texts.error);
      }

      return json.data;
    };

    choose.addEventListener('click', () => file.click());

    file.addEventListener('change', async () => {
      const chosen = file.files[0];
      file.value = '';

      if (!chosen || sending) {
        return;
      }

      if (!file.accept.split(',').includes(chosen.type)) {
        say(texts.format, true);
        return;
      }

      sending = true;
      choose.disabled = true;
      remove.disabled = true;
      say(texts.sending);

      try {
        const photo = await shrink(chosen);

        if (Number(box.dataset.max) && photo.size > Number(box.dataset.max)) {
          throw new Error(texts.tooBig);
        }

        const sent = await request('upload', photo, chosen.name);
        show(sent.path, sent.url);
        say(texts.done);
      } catch (e) {
        // TypeError : serveur injoignable (message du navigateur, en anglais)
        say(e instanceof TypeError ? texts.error : e.message, true);
      } finally {
        sending = false;
        choose.disabled = false;
        remove.disabled = false;
      }
    });

    remove.addEventListener('click', () => {
      // Le champ est vidé dans tous les cas ; le serveur n'efface que la photo envoyée à l'instant
      request('remove').catch(() => {});
      show('', '');
      say(texts.removed);
      choose.focus();
    });

    // Formulaire envoyé pendant l'envoi de la photo : elle manquerait
    if (input.form) {
      input.form.addEventListener('submit', (event) => {
        const task = input.form.querySelector('input[name="task"]');

        if (sending && !(task && task.value.endsWith('.cancel'))) {
          event.preventDefault();
          say(texts.wait, true);
          status.scrollIntoView({ block: 'center' });
        }
      });
    }
  };

  const init = (root) => root.querySelectorAll('.collector-image-upload:not([data-ready])').forEach((box) => {
    box.dataset.ready = '1';
    setup(box);
  });

  document.addEventListener('DOMContentLoaded', () => init(document));
  document.addEventListener('joomla:updated', (event) => init(event.target));
})();
