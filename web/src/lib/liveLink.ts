/**
 * The viewer's link to new requests. The socket is the primary path; polling every
 * 2 s takes over whenever the socket is not subscribed (mall Wi-Fi, Reverb down).
 */
export type SocketStatus = "disabled" | "connecting" | "subscribed" | "down";

export type LiveLink = "live" | "polling" | "offline";

export function liveLink(socket: SocketStatus, apiReachable: boolean): LiveLink {
  if (!apiReachable) return "offline";
  return socket === "subscribed" ? "live" : "polling";
}

/** Poll only while the socket cannot deliver. */
export function shouldPoll(socket: SocketStatus): boolean {
  return socket !== "subscribed";
}

export function liveLinkLabel(link: LiveLink, socket: SocketStatus, count: number): string {
  switch (link) {
    case "live":
      return `Live · ${count} captured`;
    case "polling":
      return socket === "disabled"
        ? `Polling every 2 s · ${count} captured`
        : `Reconnecting · polling every 2 s`;
    case "offline":
      return "Offline · retrying";
  }
}
