import { useEffect, useState } from "react";
import { useAuth } from "contexts/jwt-provider";
import {
  getTodosPercentages,
  getTodosDaysCount,
} from "services/dashboard.service";
import toast from "react-hot-toast";
import { TodosPercentages } from "types/Todo";

export const useAnalytics = (): TodosPercentages => {
  const [result, setResult] = useState<TodosPercentages>();

  const { getAccessTokenSilently } = useAuth();

  useEffect(() => {
    (async () => {
      try {
        const accessToken = await getAccessTokenSilently();
        const { data: percentages, error } = await getTodosPercentages({
          accessToken,
        });
        const { data: days } = await getTodosDaysCount({ accessToken });

        if (error) {
          toast.error(error.message);
        }

        const hundred = Number(percentages?.hundred) || 0;
        const aboveFifty = Number(percentages?.aboveFifty) || 0;
        const belowFifty = Number(percentages?.belowFifty) || 0;

        setResult({
          hundred,
          aboveFifty,
          belowFifty,
          total: hundred + aboveFifty + belowFifty,
          days: Number(days) || 0,
        });
      } catch (err) {
        console.error(err);
      }
    })();
  }, [getAccessTokenSilently, setResult]);

  return (
    result ?? {
      hundred: 0,
      aboveFifty: 0,
      belowFifty: 0,
      total: 0,
      days: 0,
    }
  );
};
