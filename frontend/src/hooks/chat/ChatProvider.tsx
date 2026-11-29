import React, { createContext, useContext } from "react";
import { useChat, UseChatReturnType } from "./useChat";

const ChatContext = createContext<UseChatReturnType | undefined>(undefined);

export const ChatProvider = ({
  children,
}: {
  children: React.ReactNode;
}): React.ReactElement => {
  const chat = useChat();

  return <ChatContext.Provider value={chat}>{children}</ChatContext.Provider>;
};

export const useChatContext = (): UseChatReturnType => {
  const context = useContext(ChatContext);

  if (!context) {
    throw new Error("useChatContext must be used within a ChatProvider");
  }

  return context;
};
