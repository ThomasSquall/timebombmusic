import { Todo } from "types/Todo";
import { useCallback, useEffect, useState } from "react";
import { useAuth } from "contexts/jwt-provider";
import { completeTodo, getTodayTodos } from "services/todos.service";
import { toast } from 'react-hot-toast';

type UseTodosReturnType = {
  UpdateTodoCompleted: (index: number, completed: boolean) => void;
  todos: Todo[];
};

const useTodos = (): UseTodosReturnType => {
  const [todos, setTodos] = useState<Todo[]>([]);
  const { getAccessTokenSilently } = useAuth();

  const UpdateTodoCompleted = useCallback(
    async (index: number, completed: boolean) => {
      const previous = todos[index];
      if (!previous) return;

      const applyCompleted = (value: boolean) =>
        setTodos((current) =>
          current.map((t) =>
            t.id === previous.id ? { ...t, completed: value } : t
          )
        );

      // optimistic update
      applyCompleted(completed);

      try {
        const accessToken = await getAccessTokenSilently();
        const { error } = await completeTodo({
          accessToken,
          id: previous.id,
          completed,
        });

        if (error) {
          applyCompleted(previous.completed);
          toast.error(error.message);
          return;
        }

        toast.success("Todo aggiornata con successo");
      } catch (err) {
        console.error(err);
        applyCompleted(previous.completed);
        toast.error("Qualcosa è andato storto!");
      }
    },
    [todos, getAccessTokenSilently]
  );

  useEffect(() => {
    (async () => {
      try {
        const accessToken = await getAccessTokenSilently();
        const { data, error } = await getTodayTodos({ accessToken });

        if (error) {
          toast.error(error.message);
          setTodos([]);
          return;
        }

        setTodos(Array.isArray(data) ? (data as Todo[]) : []);
      } catch (err) {
        console.error(err);
      }
    })();
  }, [getAccessTokenSilently, setTodos]);

  return {
    UpdateTodoCompleted,
    todos,
  };
};

export default useTodos;
