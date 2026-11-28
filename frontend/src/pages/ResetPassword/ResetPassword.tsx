import React from "react";
import { Link as RouterLink, useNavigate, useSearchParams } from "react-router-dom";
import {
  Alert,
  Box,
  Button,
  FormHelperText,
  Link,
  TextField,
} from "@mui/material";
import { useFormik } from "formik";
import * as Yup from "yup";
import { AuthLayout } from "components/layout/AuthLayout";
import { resetPassword } from "services/auth.service";
import { useMounted } from "hooks/utils";

export const ResetPassword = (): React.ReactElement => {
  const isMounted = useMounted();
  const navigate = useNavigate();
  const [searchParams] = useSearchParams();
  const token = searchParams.get("token") ?? "";
  const email = searchParams.get("email") ?? "";

  const formik = useFormik({
    initialValues: {
      password: "",
      passwordConfirmation: "",
      submit: null,
    },
    validationSchema: Yup.object({
      password: Yup.string()
        .min(8, "La password deve avere almeno 8 caratteri")
        .max(255)
        .required("La nuova password è obbligatoria"),
      passwordConfirmation: Yup.string()
        .oneOf([Yup.ref("password")], "Le password non coincidono")
        .required("Conferma la nuova password"),
    }),
    onSubmit: async (values, helpers): Promise<void> => {
      const { error } = await resetPassword({
        token,
        email,
        password: values.password,
        passwordConfirmation: values.passwordConfirmation,
      });

      if (!isMounted()) {
        return;
      }

      if (error) {
        helpers.setErrors({ submit: error.message as any });
        helpers.setSubmitting(false);
        return;
      }

      navigate("/login", { state: { passwordReset: true } });
    },
  });

  if (!token || !email) {
    return (
      <AuthLayout title="Reimposta password">
        <Alert severity="error">
          Il link per reimpostare la password non è valido. Richiedine uno nuovo.
        </Alert>
        <Box sx={{ mt: 3, textAlign: "center" }}>
          <Link component={RouterLink} to="/forgot-password" variant="body2">
            Richiedi un nuovo link
          </Link>
        </Box>
      </AuthLayout>
    );
  }

  return (
    <AuthLayout
      title="Reimposta password"
      subtitle={`Scegli una nuova password per ${email}`}
    >
      <form noValidate onSubmit={formik.handleSubmit}>
        <TextField
          autoFocus
          autoComplete="new-password"
          error={Boolean(formik.touched.password && formik.errors.password)}
          fullWidth
          helperText={formik.touched.password && formik.errors.password}
          label="Nuova password"
          margin="normal"
          name="password"
          onBlur={formik.handleBlur}
          onChange={formik.handleChange}
          type="password"
          value={formik.values.password}
        />
        <TextField
          autoComplete="new-password"
          error={Boolean(
            formik.touched.passwordConfirmation &&
              formik.errors.passwordConfirmation
          )}
          fullWidth
          helperText={
            formik.touched.passwordConfirmation &&
            formik.errors.passwordConfirmation
          }
          label="Conferma nuova password"
          margin="normal"
          name="passwordConfirmation"
          onBlur={formik.handleBlur}
          onChange={formik.handleChange}
          type="password"
          value={formik.values.passwordConfirmation}
        />
        {formik.errors.submit && (
          <Box sx={{ mt: 3 }}>
            <FormHelperText error>{formik.errors.submit as string}</FormHelperText>
            <Link component={RouterLink} to="/forgot-password" variant="body2">
              Richiedi un nuovo link
            </Link>
          </Box>
        )}
        <Box sx={{ mt: 2 }}>
          <Button
            disabled={formik.isSubmitting}
            fullWidth
            size="large"
            type="submit"
            variant="contained"
          >
            Salva nuova password
          </Button>
        </Box>
      </form>
      <Box sx={{ mt: 3, textAlign: "center" }}>
        <Link component={RouterLink} to="/login" variant="body2">
          Torna al login
        </Link>
      </Box>
    </AuthLayout>
  );
};

export default ResetPassword;
