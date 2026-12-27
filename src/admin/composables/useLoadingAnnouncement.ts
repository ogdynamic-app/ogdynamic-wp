import { onMounted, onUnmounted, shallowRef, watch } from "vue";

/**
 * Text for a polite live region announcing a loading area.
 *
 * A live region only announces *changes*, so the status element must mount
 * empty and receive its text afterwards — text arriving together with the
 * element is never announced (skeleton guidance). VoiceOver also skips a
 * message identical to the previous one from the same region, even when the
 * region was emptied in between, so a repeat gets a no-break space appended:
 * it differs, and is not read aloud.
 *
 * @param message Getter for the announcement text; empty string = idle.
 * @returns Read-only text to render inside a persistent `role="status"`
 *   element that lives outside the skeleton it announces.
 */
export function useLoadingAnnouncement(message: () => string) {
  const announcement = shallowRef("");
  // The last *non-empty* message: the emptying between loads must not hide
  // a repeat from the NBSP check below.
  let last = "";
  let timer: ReturnType<typeof setTimeout> | undefined;

  function apply(next: string) {
    if (!next) {
      announcement.value = "";
      return;
    }

    announcement.value = next === last ? `${next}\u00A0` : next;
    last = next;
  }

  // The region exists only once mounted; set the initial text after that.
  // A load finishing inside the window cancels the announcement — there is
  // nothing left to wait for by the time it would have fired.
  onMounted(() => {
    timer = setTimeout(() => apply(message()), 100);
  });

  watch(message, (next) => {
    clearTimeout(timer);
    apply(next);
  });

  onUnmounted(() => clearTimeout(timer));

  return announcement;
}
