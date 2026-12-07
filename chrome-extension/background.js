chrome.runtime.onInstalled.addListener(() => {
  chrome.contextMenus.create({
    id: "translate-darija",
    title: "Traduire en Darija",
    contexts: ["selection"]
  });
  chrome.sidePanel.setPanelBehavior({ openPanelOnActionClick: true });
});

chrome.contextMenus.onClicked.addListener((info, tab) => {
  if (info.menuItemId !== "translate-darija") return;
  // open() doit être appelé tout de suite, dans le geste de l'utilisateur
  chrome.sidePanel.open({ windowId: tab.windowId });
  chrome.storage.session.set({ pendingText: info.selectionText, ts: Date.now() });
});